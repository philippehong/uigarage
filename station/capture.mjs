#!/usr/bin/env node
/**
 * capture.mjs
 *
 * The station's capture script. `php artisan station:work` starts it once
 * per website: JSON in on stdin, JSON out on stdout, logs on stderr.
 * It finds the pages worth capturing, screenshots each one on desktop,
 * tablet and mobile with Playwright, splits it into sections, and guesses
 * their types with DOM rules (the "heuristic" tagger).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings          - devices, density, height limit, timeouts
 * 2. CaptureFailure    - an error that carries a step and a reason
 * 3. Helpers           - stderr log, stdin reader, robots.txt loader
 * 4. openPage()        - load a URL, check it is a real page, prepare it
 * 5. screenshotTall()  - full-page PNG built from tiles (no size limit)
 * 6. discoverPages()   - links and the site icon from the home page
 * 6b. fetchSiteIcon()  - best declared icon as a 256x256 PNG (spec 004)
 * 7. capturePage()     - one URL on every device, then the result body
 * 8. main()            - read input, run, print output ({pages, icon});
 *                        icon_only: true skips the pages (icon backfill)
 * ---------------------------------------------------------
 *
 * Contract: specs/001-first-real-slice/contracts/station-capture-runner.md
 * Spec: specs/003-capture-station/spec.md
 * Called by: app/Services/StationClient/CaptureRunner.php
 */

import { mkdir, rm, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { chromium } from 'playwright';
import sharp from 'sharp';
import {
    collectLinks,
    dismissOverlays,
    findBlocks,
    FREEZE_CSS,
    hideFloatingLayers,
    measurePaths,
} from './lib/measure.mjs';
import { collectIconLinks, manifestIcons, rankIcons } from './lib/icons.mjs';
import { isAllowed, parseRobots } from './lib/robots.mjs';
import { buildSections } from './lib/sections.mjs';
import {
    cleanPageUrl,
    localePrefix,
    pageTypeFromPath,
    pickPagesToCapture,
} from './lib/urls.mjs';

// ──────────────────────────────────────────────
// 1. Settings
// ──────────────────────────────────────────────
// CSS widths must match the server's Device enum (1440, 768, 390).
// Density 2 gives retina-sharp masters. Pages are cut at 16,000 CSS px:
// a longer page is rare, and a 2x master would pass 32,000 px.
const DEVICES = {
    desktop: {
        viewport: { width: 1440, height: 900 },
        isMobile: false,
        hasTouch: false,
    },
    tablet: {
        viewport: { width: 768, height: 1024 },
        isMobile: true,
        hasTouch: true,
    },
    mobile: {
        viewport: { width: 390, height: 844 },
        isMobile: true,
        hasTouch: true,
    },
};
const DENSITY = 2;
const MAX_PAGE_HEIGHT = 16000;
const TILE_HEIGHT = 4000;
const NAVIGATION_TIMEOUT = 45000;
const TAGGER = { driver: 'heuristic', model: null, prompt_version: 'h1' };

// ──────────────────────────────────────────────
// 2. CaptureFailure
// ──────────────────────────────────────────────
// step and reason must be values of the server's CaptureStep and
// FailureReason enums, or the failure post is refused.
class CaptureFailure extends Error {
    constructor(step, reason, message) {
        super(message);
        this.step = step;
        this.reason = reason;
    }
}

// ──────────────────────────────────────────────
// 3. Helpers
// ──────────────────────────────────────────────
// stdout is reserved for the final JSON, so progress goes to stderr,
// which the PHP runner only shows when the script fails.
const log = (message) => process.stderr.write(`[capture] ${message}\n`);

async function readStdin() {
    const chunks = [];
    for await (const chunk of process.stdin) {
        chunks.push(chunk);
    }
    return JSON.parse(Buffer.concat(chunks).toString('utf8'));
}

// No robots.txt (or an unreachable one) means everything is allowed,
// which is how crawlers read a missing file.
async function loadRobotsRules(origin) {
    try {
        const response = await fetch(`${origin}/robots.txt`, {
            signal: AbortSignal.timeout(10000),
            redirect: 'follow',
        });
        return response.ok ? parseRobots(await response.text()) : [];
    } catch {
        return [];
    }
}

const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

// ──────────────────────────────────────────────
// 4. openPage()
// ──────────────────────────────────────────────
// Loads the URL and turns the usual dead ends into clear failures:
// bot walls, error pages and login redirects. Then it scrolls through
// the page so lazy images load, closes consent banners and hides
// floating widgets, and returns to the top.
async function openPage(page, url) {
    let response;
    try {
        response = await page.goto(url, {
            waitUntil: 'domcontentloaded',
            timeout: NAVIGATION_TIMEOUT,
        });
    } catch (error) {
        throw new CaptureFailure(
            'capture',
            'timeout',
            `Could not load ${url}: ${error.message.split('\n')[0]}`,
        );
    }

    const status = response?.status() ?? 0;
    if ([401, 403, 429, 503].includes(status)) {
        throw new CaptureFailure('capture', 'blocked', `HTTP ${status}`);
    }
    if (status >= 400) {
        throw new CaptureFailure('capture', 'blank_page', `HTTP ${status}`);
    }

    await page
        .waitForLoadState('networkidle', { timeout: 15000 })
        .catch(() => log(`network never went idle on ${url}`));

    const title = await page.title();
    if (
        /just a moment|attention required|access denied|are you a robot|captcha/i.test(
            title,
        )
    ) {
        throw new CaptureFailure(
            'capture',
            'blocked',
            `Bot check page: "${title}"`,
        );
    }

    const requestedPath = new URL(url).pathname;
    const finalPath = new URL(page.url()).pathname;
    if (
        !/login|sign-?in/i.test(requestedPath) &&
        /\/(login|log-in|signin|sign-in|auth)(\/|$)/i.test(finalPath)
    ) {
        throw new CaptureFailure(
            'capture',
            'login_required',
            `Redirected to ${page.url()}`,
        );
    }

    await page.addStyleTag({ content: FREEZE_CSS });
    await page.evaluate(dismissOverlays);

    // Scroll in viewport steps so lazy-loaded images and reveal animations
    // fire, then wait a moment for the images that just started loading.
    const viewportHeight = page.viewportSize().height;
    for (let step = 0; step < 40; step++) {
        const atBottom = await page.evaluate((distance) => {
            scrollBy(0, distance);
            return (
                scrollY + innerHeight >=
                document.documentElement.scrollHeight - 2
            );
        }, viewportHeight);
        await wait(150);
        if (atBottom) break;
    }
    await page
        .waitForLoadState('networkidle', { timeout: 8000 })
        .catch(() => {});

    await page.evaluate(hideFloatingLayers);
    await page.evaluate(() => scrollTo(0, 0));
    await wait(400);

    const textLength = await page.evaluate(
        () => (document.body?.innerText ?? '').trim().length,
    );
    if (textLength < 40) {
        throw new CaptureFailure(
            'capture',
            'blank_page',
            'The page has almost no text.',
        );
    }

    return title;
}

// ──────────────────────────────────────────────
// 5. screenshotTall()
// ──────────────────────────────────────────────
// One huge screenshot can come back blank or repeated past about 16,000
// device pixels in Chromium. Taking 4,000 CSS px tiles and joining them
// with sharp avoids that limit. The result is exactly
// cssWidth x height CSS px at DENSITY, as the station API expects.
async function screenshotTall(page, cssWidth, height, file) {
    const tiles = [];
    for (let top = 0; top < height; top += TILE_HEIGHT) {
        const tileHeight = Math.min(TILE_HEIGHT, height - top);
        const buffer = await page.screenshot({
            fullPage: true,
            clip: { x: 0, y: top, width: cssWidth, height: tileHeight },
            animations: 'disabled',
        });
        tiles.push({ input: buffer, top: top * DENSITY, left: 0 });
    }

    await sharp({
        create: {
            width: cssWidth * DENSITY,
            height: height * DENSITY,
            channels: 4,
            background: { r: 255, g: 255, b: 255, alpha: 1 },
        },
        limitInputPixels: false,
    })
        .composite(tiles)
        .png({ compressionLevel: 9 })
        .toFile(file);
}

// ──────────────────────────────────────────────
// 6. discoverPages()
// ──────────────────────────────────────────────
// Reads the home page's links on desktop, and the locale prefix if the
// home page redirected to one (stripe.com to stripe.com/au). If it fails,
// discovery returns nothing and only the known pages are captured (the
// home page then reports its own failure).
async function discoverPages(browser, homeUrl, domain, workDir) {
    const context = await browser.newContext({
        viewport: DEVICES.desktop.viewport,
    });
    try {
        const page = await context.newPage();
        await page.goto(homeUrl, {
            waitUntil: 'domcontentloaded',
            timeout: NAVIGATION_TIMEOUT,
        });
        await page
            .waitForLoadState('networkidle', { timeout: 10000 })
            .catch(() => {});
        const hrefs = await page.evaluate(collectLinks);

        return {
            links: hrefs
                .map((href) => cleanPageUrl(href, homeUrl, domain))
                .filter(Boolean),
            prefix: localePrefix(new URL(page.url()).pathname),
            icon: await fetchSiteIcon(context, page, workDir),
        };
    } catch (error) {
        log(`discovery failed: ${error.message.split('\n')[0]}`);
        return { links: [], prefix: '', icon: null };
    } finally {
        await context.close();
    }
}

// ──────────────────────────────────────────────
// 6b. fetchSiteIcon()
// ──────────────────────────────────────────────
// Tries the site's icons best-first (see lib/icons.mjs) through the
// page's own browser context, so cookies and redirects behave like the
// browser. Each one is decoded and fitted into 256x256 on a transparent
// square. The sharpest real image wins; one of 180 px or more ends the
// search. A site with no usable icon gives null, never a failure: the
// icon is a nice-to-have and must not cost a capture.
const ICON_SIZE = 256;
const ICON_GOOD_ENOUGH = 180;
const ICON_MAX_BYTES = 5 * 1024 * 1024;

async function fetchSiteIcon(context, page, workDir) {
    try {
        const { icons, manifest } = await page.evaluate(collectIconLinks);
        const candidates = [...icons];

        if (manifest) {
            const manifestUrl = new URL(manifest, page.url()).href;
            const response = await context.request
                .get(manifestUrl, { timeout: 10000 })
                .catch(() => null);
            if (response?.ok()) {
                const json = await response.json().catch(() => null);
                candidates.push(...manifestIcons(json, manifestUrl));
            }
        }

        let best = null;
        for (const candidate of rankIcons(candidates, page.url())) {
            const icon = await decodeIcon(context, candidate.url);
            if (icon && (!best || icon.size > best.size)) {
                best = icon;
            }
            if (best && best.size >= ICON_GOOD_ENOUGH) {
                break;
            }
        }

        if (!best) {
            log('no usable site icon');
            return null;
        }

        const path = join(workDir, 'icon.png');
        await writeFile(path, best.png);
        log(`site icon from ${best.url} (${best.size} px)`);

        return path;
    } catch (error) {
        log(
            `site icon failed: ${String(error.message ?? error).split('\n')[0]}`,
        );
        return null;
    }
}

// One candidate: download, decode (SVG is rendered at high density so it
// stays sharp), fit into the square. Anything sharp cannot read, such as
// most .ico files, gives null and the next candidate is tried.
async function decodeIcon(context, url) {
    try {
        const response = await context.request.get(url, { timeout: 10000 });
        if (!response.ok()) {
            return null;
        }
        const body = await response.body();
        if (body.length === 0 || body.length > ICON_MAX_BYTES) {
            return null;
        }

        const image = sharp(body, { density: 384 });
        const meta = await image.metadata();
        if (!meta.width || !meta.height) {
            return null;
        }

        const png = await image
            .resize(ICON_SIZE, ICON_SIZE, {
                fit: 'contain',
                background: { r: 0, g: 0, b: 0, alpha: 0 },
            })
            .png()
            .toBuffer();

        return { url, png, size: Math.min(meta.width, meta.height) };
    } catch {
        // Not an image sharp can read; the caller tries the next one.
        return null;
    }
}

// ──────────────────────────────────────────────
// 7. capturePage()
// ──────────────────────────────────────────────
// Desktop runs first: its blocks define the sections, and tablet and
// mobile measure the same elements again. A failure on desktop fails the
// page; a failure on tablet or mobile only drops that device.
async function capturePage(
    browser,
    url,
    index,
    input,
    robotsRules,
    browserVersion,
    prefix,
) {
    const path = new URL(url).pathname;
    if (!isAllowed(robotsRules, path)) {
        throw new CaptureFailure(
            'discover',
            'robots_disallowed',
            `robots.txt disallows ${path}`,
        );
    }

    const directory = join(input.work_dir, String(index + 1));
    await mkdir(directory, { recursive: true });

    const devices = [
        'desktop',
        ...input.devices.filter(
            (device) => device !== 'desktop' && DEVICES[device],
        ),
    ];
    const masters = {};
    const sizes = {};
    let blocks = [];
    let title = null;
    let isTruncated = false;

    for (const device of devices) {
        const settings = DEVICES[device];
        const context = await browser.newContext({
            viewport: settings.viewport,
            deviceScaleFactor: DENSITY,
            isMobile: settings.isMobile,
            hasTouch: settings.hasTouch,
            reducedMotion: 'reduce',
            locale: 'en-US',
        });

        try {
            const page = await context.newPage();
            const pageTitle = await openPage(page, url);
            const fullHeight = await page.evaluate(() =>
                Math.ceil(document.documentElement.scrollHeight),
            );
            const height = Math.min(fullHeight, MAX_PAGE_HEIGHT);
            const cssWidth = settings.viewport.width;

            if (device === 'desktop') {
                title = pageTitle || null;
                isTruncated = fullHeight > MAX_PAGE_HEIGHT;
                blocks = (await page.evaluate(findBlocks)).map((block) => ({
                    ...block,
                    boxes: { desktop: block.rect },
                }));
                if (blocks.length === 0) {
                    throw new CaptureFailure(
                        'segment',
                        'segment_failed',
                        'No sections found on the page.',
                    );
                }
            } else {
                const rects = await page.evaluate(
                    measurePaths,
                    blocks.map((block) => block.path),
                );
                blocks.forEach((block) => {
                    if (rects[block.path])
                        block.boxes[device] = rects[block.path];
                });
            }

            const file = join(directory, `${device}.png`);
            await screenshotTall(page, cssWidth, height, file);
            masters[device] = {
                path: file,
                css_width: cssWidth,
                density: DENSITY,
                browser_version: browserVersion,
            };
            sizes[device] = { cssWidth, height };
            log(
                `${url} ${device}: ${cssWidth}x${height}${fullHeight > height ? ' (cut)' : ''}`,
            );
        } catch (error) {
            if (device === 'desktop') throw error;
            log(`${url} ${device} skipped: ${error.message.split('\n')[0]}`);
        } finally {
            await context.close();
        }
    }

    const sections = buildSections(blocks, sizes);
    if (sections.length === 0) {
        throw new CaptureFailure(
            'segment',
            'segment_failed',
            'No section fits inside the captured page.',
        );
    }

    return {
        url,
        status: 'ok',
        masters,
        result: {
            title: title ? title.slice(0, 255) : null,
            page_type: pageTypeFromPath(url, prefix),
            is_truncated: isTruncated,
            tagger: TAGGER,
            sections,
        },
    };
}

// ──────────────────────────────────────────────
// 8. main()
// ──────────────────────────────────────────────
// Exit code 0 whenever the run finished, even if some pages failed: each
// failure is reported per page. Only a crash (no browser, bad input)
// exits 1, and the PHP worker then fails every page of the run.
async function main() {
    const input = await readStdin();
    const domain = input.website.domain;
    const knownUrls = input.pages
        .map((page) => cleanPageUrl(page.url, page.url, domain))
        .filter(Boolean);
    const homeUrl = knownUrls[0] ?? `https://${domain}/`;

    await rm(input.work_dir, { recursive: true, force: true });
    await mkdir(input.work_dir, { recursive: true });

    const browser = await chromium.launch();
    const output = [];
    let icon = null;

    try {
        const browserVersion = browser.version();
        const robotsRules = await loadRobotsRules(new URL(homeUrl).origin);
        const discovered = await discoverPages(
            browser,
            homeUrl,
            domain,
            input.work_dir,
        );
        const { links, prefix } = discovered;
        icon = discovered.icon;

        // icon_only backfills the icon of a website captured before spec
        // 004: no page is captured.
        const urls = input.icon_only
            ? []
            : pickPagesToCapture(
                  knownUrls.length ? knownUrls : [homeUrl],
                  links,
                  Math.max(1, input.max_pages ?? 8),
                  prefix,
              );
        log(`${domain}: capturing ${urls.length} page(s)`);

        for (const [index, url] of urls.entries()) {
            try {
                output.push(
                    await capturePage(
                        browser,
                        url,
                        index,
                        input,
                        robotsRules,
                        browserVersion,
                        prefix,
                    ),
                );
            } catch (error) {
                const failure =
                    error instanceof CaptureFailure
                        ? {
                              step: error.step,
                              reason: error.reason,
                              message: error.message.slice(0, 1000),
                          }
                        : {
                              step: 'capture',
                              reason: 'timeout',
                              message: String(error.message ?? error).slice(
                                  0,
                                  1000,
                              ),
                          };
                log(`${url} failed: ${failure.reason} (${failure.message})`);
                output.push({ url, status: 'failed', failure });
            }
        }
    } finally {
        await browser.close();
    }

    process.stdout.write(JSON.stringify({ pages: output, icon }));
}

main().catch((error) => {
    log(`crashed: ${error.stack ?? error}`);
    process.exit(1);
});
