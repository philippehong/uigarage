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
 * 3. Helpers           - stderr log, stdin reader, robots.txt loader,
 *                       prepareBlocking() for ads, chats and consent
 * 4. openPage()        - load a URL, check it is a real page, prepare it
 * 5. screenshotTall()  - one-pass full-page PNG, the fallback when a
 *                       page keeps changing while scrolled (the normal
 *                       path is captureTiles() in lib/tiles.mjs)
 *    shootMaster()     - tiles, measured again if the page grew, else
 *                       the one-pass fallback
 * 6. discoverPages()   - main-navigation links (menus opened by hover) and all links
 *    findDetailPages() - one article from each listing page (lib/details.mjs)
 * 7. capturePage()     - one URL on every device, then the result body
 *    readStructures()   - layout tree, tokens and copy per section
 *    readPageFonts()    - fonts and their source (lib/fonts.mjs, fonts-source.mjs)
 *    readPageMeta()     - meta description, OG tags and first h1 (spec 006 US6)
 *    snapToWhitespace() - move section lines into the blank space between
 * 8. main()            - start Chrome (lib/browser.mjs), read input,
 *                       run, print output
 * ---------------------------------------------------------
 *
 * Contract: specs/001-first-real-slice/contracts/station-capture-runner.md
 * Spec: specs/003-capture-station/spec.md
 * Called by: app/Services/StationClient/CaptureRunner.php
 */

import { mkdir, rm } from 'node:fs/promises';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';
import sharp from 'sharp';
import { attachBlocking, loadBlocker } from './lib/blocking.mjs';
import { launchBrowser } from './lib/browser.mjs';
import { attachConsent } from './lib/consent.mjs';
import {
    collectLinks,
    collectNavLinks,
    dismissOverlays,
    findBlocks,
    findOverlayCandidates,
    FREEZE_CSS,
    hideFloatingLayers,
    measurePaths,
} from './lib/measure.mjs';
import { blockingOverlays } from './lib/overlays.mjs';
import { isAllowed, parseRobots } from './lib/robots.mjs';
import {
    collectContentLinks,
    listingsToOpen,
    rankDetailLinks,
} from './lib/details.mjs';
import {
    blockKey,
    buildSections,
    groupBlocks,
    titleOnlyLeft,
} from './lib/sections.mjs';
import { fillGaps, rowProfile, snapBoxes, trimTopNested } from './lib/snap.mjs';
import { readFonts } from './lib/fonts.mjs';
import { describeFonts } from './lib/fonts-source.mjs';
import { extractSection } from './lib/structure.mjs';
import { parseMeta } from '../resources/node/lib/meta.mjs';
import { captureTiles, heightMoved } from './lib/tiles.mjs';
import { TimeLimitError, withTimeLimit } from './lib/time-limit.mjs';
import { isEndless, shotHeight } from './lib/page-height.mjs';
import {
    cleanPageUrl,
    homeUrlFor,
    withTrailingSlash,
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
const TILE_HEIGHT = 4000;
const NAVIGATION_TIMEOUT = 45000;
// One page, all three devices. A normal page takes under a minute and a
// 40,000 px page about three. Past this the browser is restarted and only
// this page fails (station/lib/time-limit.mjs).
const PAGE_TIME_LIMIT = 6 * 60 * 1000;
// h2: rules plus the lessons learned from review (input.lessons).
const TAGGER = { driver: 'heuristic', model: null, prompt_version: 'h2' };
// The compiled ad-block engine is cached here for a day (git-ignored).
const CACHE_DIR = fileURLToPath(new URL('./.cache', import.meta.url));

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

// Turns on ad, tracker and chat blocking (when the engine loaded) and the
// consent pop-up answerer for one page, before it navigates. Neither is
// required: if one cannot start, the capture goes on without it and the
// older DOM clean-up in openPage() still runs.
async function prepareBlocking(page, blocker, url) {
    let blocking = null;
    let consent = null;
    if (blocker) {
        blocking = await attachBlocking(page, blocker).catch((error) => {
            log(`${url}: blocking off (${error.message})`);
            return null;
        });
    }
    consent = await attachConsent(page).catch((error) => {
        log(`${url}: consent answering off (${error.message})`);
        return null;
    });
    return { blocking, consent };
}

// ──────────────────────────────────────────────
// 4. openPage()
// ──────────────────────────────────────────────
// Loads the URL and turns the usual dead ends into clear failures:
// bot walls, error pages and login redirects. Then it scrolls through
// the page so lazy images load, closes consent banners and hides
// floating widgets, and returns to the top.
async function openPage(page, url, consent = null) {
    let response;
    try {
        response = await page.goto(url, {
            waitUntil: 'domcontentloaded',
            timeout: NAVIGATION_TIMEOUT,
        });
        // Our URLs have no final slash. Some sites serve 404 without it
        // and never redirect (Framer's blog posts), so try once with it.
        const slashed = withTrailingSlash(url);
        if (response?.status() === 404 && slashed !== url) {
            response = await page.goto(slashed, {
                waitUntil: 'domcontentloaded',
                timeout: NAVIGATION_TIMEOUT,
            });
        }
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

    // Frames that loaded before the listener fired get the consent script
    // now; then autoconsent gets a few seconds to click "reject".
    await consent?.injectAll();
    await page
        .waitForLoadState('networkidle', { timeout: 15000 })
        .catch(() => log(`network never went idle on ${url}`));
    await consent?.waitForDone();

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

    // A pop-up that survived every clean-up step would cover the hero in
    // the master, so the page fails instead of being saved that way.
    const overlays = blockingOverlays(
        await page.evaluate(findOverlayCandidates),
        page.viewportSize(),
    );
    if (overlays.length > 0) {
        throw new CaptureFailure(
            'capture',
            'overlay_not_closed',
            `A layer still covers ${Math.round(overlays[0].cover * 100)}% of the first screen: ${overlays[0].label}`,
        );
    }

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

const pageHeight = (page) =>
    page.evaluate(() => Math.ceil(document.documentElement.scrollHeight));

// Tiles first, so content that only draws on screen is in the master.
// Scrolling for the tiles can make a page load more and grow, which would
// put the section boxes in the wrong place: then it is measured and tiled
// again. A page still changing after that (rows re-rendered as you
// scroll) gets one pass without scrolling, matching a fresh measure.
// An endless list (framer.com/community/gallery) loads more cards while
// the tiles are taken, and grows by screens each time. Measuring again
// would only chase it, so the first pass, shot at the height the page
// had when it opened, is kept.
async function shootMaster(page, measure, cssWidth, file) {
    let measured = await measure();
    await captureTiles(page, cssWidth, measured.height, DENSITY, file);
    const after = await pageHeight(page);
    if (!heightMoved(measured.fullHeight, after)) {
        return { ...measured, how: 'tiles' };
    }
    if (isEndless(measured.fullHeight, after, page.viewportSize().height)) {
        return { ...measured, how: 'tiles, endless list kept at first height' };
    }

    measured = await measure();
    await captureTiles(page, cssWidth, measured.height, DENSITY, file);
    if (!heightMoved(measured.fullHeight, await pageHeight(page))) {
        return { ...measured, how: 'tiles, measured again after growth' };
    }

    measured = await measure();
    await page.evaluate(() => scrollTo(0, 0));
    await screenshotTall(page, cssWidth, measured.height, file);
    return { ...measured, how: 'one pass (page kept changing)' };
}

// ──────────────────────────────────────────────
// 6. discoverPages()
// ──────────────────────────────────────────────
// Reads the home page's links on desktop, and the locale prefix if the
// home page redirected to one (stripe.com to stripe.com/au). If it fails,
// discovery returns nothing and only the known pages are captured (the
// home page then reports its own failure).
// Some menus (Stripe) only add their dropdown links when you hover the
// menu button. We hover each top-level menu item in the header, then read
// the links after each one, so those pages are found too.
const MENU_TRIGGERS =
    'header button, header [aria-haspopup], header [aria-expanded], nav button, nav [aria-haspopup], nav [aria-expanded]';
const MAX_MENU_TRIGGERS = 12;

async function openMenusAndCollect(page) {
    const found = new Set(await page.evaluate(collectNavLinks));
    const triggers = await page.locator(MENU_TRIGGERS).all();

    for (const trigger of triggers.slice(0, MAX_MENU_TRIGGERS)) {
        try {
            if (!(await trigger.isVisible())) {
                continue;
            }
            await trigger.hover({ timeout: 2000 });
            await page.waitForTimeout(400);
            for (const href of await page.evaluate(collectNavLinks)) {
                found.add(href);
            }
        } catch {
            // A trigger that moved or vanished is skipped; the rest still count.
        }
    }

    return [...found];
}

async function discoverPages(browser, homeUrl, domain) {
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
        const navHrefs = await openMenusAndCollect(page);
        const clean = (list) =>
            list
                .map((href) => cleanPageUrl(href, homeUrl, domain))
                .filter(Boolean);

        return {
            links: clean(hrefs),
            navLinks: clean(navHrefs),
            prefix: localePrefix(new URL(page.url()).pathname),
        };
    } catch (error) {
        log(`discovery failed: ${error.message.split('\n')[0]}`);
        return { links: [], navLinks: [], prefix: '' };
    } finally {
        await context.close();
    }
}

// The menu links to /blog but never to a post, so on its own the station
// never captured an article page. This opens each listing it found
// (blog, customer stories, changelog), one per kind, and returns the
// first article on it. Pages already chosen or captured, and pages
// robots.txt refuses, are passed over.
const MAX_DETAIL_TRIES = 3;

async function findDetailPages(
    browser,
    candidates,
    prefix,
    domain,
    robotsRules,
    takenPaths,
) {
    const taken = new Set(takenPaths);
    const found = [];
    const context = await browser.newContext({
        viewport: DEVICES.desktop.viewport,
    });
    try {
        for (const { kind, url } of listingsToOpen(candidates, prefix)) {
            if (!isAllowed(robotsRules, new URL(url).pathname)) {
                continue;
            }
            try {
                const page = await context.newPage();
                await page.goto(url, {
                    waitUntil: 'domcontentloaded',
                    timeout: NAVIGATION_TIMEOUT,
                });
                await page
                    .waitForLoadState('networkidle', { timeout: 10000 })
                    .catch(() => {});
                const links = (await page.evaluate(collectContentLinks))
                    .map((href) => cleanPageUrl(href, url, domain))
                    .filter(Boolean);
                await page.close();
                // Up to 3 tries: a listing can link to a removed post.
                const candidates = rankDetailLinks(
                    url,
                    links,
                    prefix,
                    (link) =>
                        !taken.has(new URL(link).pathname) &&
                        isAllowed(robotsRules, new URL(link).pathname),
                ).slice(0, MAX_DETAIL_TRIES);
                let detail = null;
                for (const candidate of candidates) {
                    // The browser, not context.request: Node's HTTP reader
                    // refuses very large headers (webflow.com: "Header
                    // overflow"). "commit" stops once the status is in.
                    const opens = async (address) => {
                        const probe = await context.newPage();
                        try {
                            const response = await probe
                                .goto(address, {
                                    waitUntil: 'commit',
                                    timeout: 15000,
                                })
                                .catch(() => null);

                            return response?.status() ?? 0;
                        } finally {
                            await probe.close().catch(() => {});
                        }
                    };
                    let status = await opens(candidate);
                    if (status === 404) {
                        status = await opens(withTrailingSlash(candidate));
                    }
                    if (status >= 200 && status < 300) {
                        detail = candidate;
                        break;
                    }
                    log(
                        `${kind}: skipped ${candidate} (HTTP ${status || 'error'})`,
                    );
                }
                if (detail) {
                    taken.add(new URL(detail).pathname);
                    found.push(detail);
                    log(`${kind} detail page: ${detail}`);
                } else {
                    log(`${kind}: no article link on ${url}`);
                }
            } catch (error) {
                log(`${kind} listing failed: ${error.message.split('\n')[0]}`);
            }
        }
    } finally {
        await context.close();
    }

    return found;
}

// ──────────────────────────────────────────────
// 7. capturePage()
// ──────────────────────────────────────────────
// Desktop runs first: its blocks define the sections, and tablet and
// mobile measure the same elements again. A failure on desktop fails the
// page; a failure on tablet or mobile only drops that device.
async function capturePage(
    browser,
    blocker,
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
    let structures = {};
    let fonts = [];
    let meta = null;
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
            const { blocking, consent } = await prepareBlocking(
                page,
                blocker,
                url,
            );
            const pageTitle = await openPage(page, url, consent);
            const answered = consent?.summary();
            log(
                `${url} ${device}: ${blocking?.blockedRequests ?? 'no'} request(s) blocked, consent ${answered?.result ?? 'off'}${answered?.cmp ? ` (${answered.cmp})` : ''}`,
            );
            const cssWidth = settings.viewport.width;
            if (device === 'desktop') {
                title = pageTitle || null;
                meta = await readPageMeta(page, url);
            }

            // Measures the page height and the section boxes. It can run
            // again when the screenshot step finds the page has changed.
            const measure = async () => {
                const fullHeight = await pageHeight(page);
                const shot = shotHeight(fullHeight);
                // A cut on any device counts: phones make a page much
                // taller, so they are cut first.
                isTruncated = isTruncated || shot.truncated;
                if (device === 'desktop') {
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
                    structures = await readStructures(
                        page,
                        blocks,
                        url,
                        input.lessons ?? {},
                    );
                    fonts = await readPageFonts(page, url);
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
                return {
                    fullHeight,
                    height: shot.height,
                };
            };

            const file = join(directory, `${device}.png`);
            const { fullHeight, height, how } = await shootMaster(
                page,
                measure,
                cssWidth,
                file,
            );
            masters[device] = {
                path: file,
                css_width: cssWidth,
                density: DENSITY,
                browser_version: browserVersion,
            };
            sizes[device] = { cssWidth, height };
            log(
                `${url} ${device}: ${cssWidth}x${height}${fullHeight > height ? ' (cut)' : ''}, ${how}`,
            );
        } catch (error) {
            if (device === 'desktop') throw error;
            log(`${url} ${device} skipped: ${error.message.split('\n')[0]}`);
        } finally {
            await context.close();
        }
    }

    const sections = buildSections(
        blocks,
        sizes,
        input.lessons ?? {},
        structures,
    );
    // Final check: a section that is only a small title is rejected in
    // review, so the log says how many are left (it should be 0).
    log(
        `${url}: ${sections.length} section(s), ${titleOnlyLeft(blocks, input.lessons ?? {})} title-only`,
    );
    if (sections.length === 0) {
        throw new CaptureFailure(
            'segment',
            'segment_failed',
            'No section fits inside the captured page.',
        );
    }
    await snapToWhitespace(sections, masters, sizes, url);

    return {
        url,
        status: 'ok',
        masters,
        result: {
            title: title ? title.slice(0, 255) : null,
            page_type: pageTypeFromPath(url, prefix),
            is_truncated: isTruncated,
            fonts,
            meta,
            tagger: TAGGER,
            sections,
        },
    };
}

// Meta description, Open Graph tags and the first h1, read from the
// rendered HTML (spec 006 US6). The server stores them, fetches the OG
// image and uses title and h1 to guess the page type. Optional: a page
// whose head cannot be read still gets captured.
async function readPageMeta(page, url) {
    try {
        // The HTML title is already sent on its own as result.title.
        const meta = parseMeta(await page.content(), url);
        delete meta.title;
        return meta;
    } catch (error) {
        log(`${url}: meta skipped (${error.message})`);
        return null;
    }
}

// Fonts that draw the page's text and where they come from (spec 006).
// Optional: a page whose fonts cannot be read still gets captured.
async function readPageFonts(page, url) {
    try {
        return describeFonts(await page.evaluate(readFonts));
    } catch (error) {
        log(`${url}: fonts skipped (${error.message})`);
        return [];
    }
}

// Reads the layout tree of every desktop section, merged the same way
// buildSections() merges them. Only adds detail, so a section that cannot
// be read keeps the station's basic structured_data.
async function readStructures(page, blocks, url, lessons) {
    const structures = {};
    // The same grouping as buildSections(), so every section finds its
    // structure under blockKey().
    const groups = groupBlocks(blocks, lessons);
    for (const group of groups) {
        try {
            structures[blockKey(group)] = await page.evaluate(extractSection, {
                selectors: group.paths ?? [group.path],
            });
        } catch (error) {
            log(
                `${url}: structure of ${group.path} skipped (${error.message})`,
            );
        }
    }
    return structures;
}

// The DOM boxes often stop short of the blank space between sections.
// Reading each master's pixels moves the shared line into that space. A
// failure here only costs the nicer crop, so it is logged, not thrown.
async function snapToWhitespace(sections, masters, sizes, url) {
    for (const [device, master] of Object.entries(masters)) {
        const trimmed = trimTopNested(sections, device);
        if (trimmed > 0) {
            log(
                `${url} ${device}: ${trimmed} box(es) started below a box on top of them`,
            );
        }
        try {
            const rows = await rowProfile(master.path, sizes[device].height);
            const moved = snapBoxes(sections, device, rows);
            const filled = fillGaps(sections, device, rows);
            log(
                `${url} ${device}: ${moved} section line(s) snapped, ${filled} gap(s) filled`,
            );
        } catch (error) {
            log(`${url} ${device}: snapping skipped (${error.message})`);
        }
    }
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
    const homeUrl = homeUrlFor(knownUrls, domain);

    await rm(input.work_dir, { recursive: true, force: true });
    await mkdir(input.work_dir, { recursive: true });

    // Google Chrome when installed, so H.264 product videos can be drawn
    // (see lib/browser.mjs). browser_version records which one ran.
    let { browser, channel } = await launchBrowser(chromium, log, DENSITY);
    const output = [];
    const blocker = await loadBlocker(CACHE_DIR).catch((error) => {
        log(`ad blocking off: ${error.message}`);
        return null;
    });

    try {
        const browserVersion = `${channel} ${browser.version()}`;
        const robotsRules = await loadRobotsRules(new URL(homeUrl).origin);
        const { links, navLinks, prefix } = await discoverPages(
            browser,
            homeUrl,
            domain,
        );
        // A retake (input.only_listed) captures the listed pages only, so
        // pages an editor is reviewing are never captured again by accident.
        const urls = pickPagesToCapture(
            knownUrls.length ? knownUrls : [homeUrl],
            input.only_listed ? [] : links,
            Math.max(1, input.max_pages ?? 25),
            prefix,
            input.only_listed ? [] : navLinks,
            input.skip_paths ?? [],
        );
        // A retake never adds pages. Otherwise one article per listing.
        if (!input.only_listed) {
            const takenPaths = [
                ...(input.skip_paths ?? []),
                ...urls.map((url) => new URL(url).pathname),
            ].map((path) => path.replace(/\/+$/, '') || '/');
            urls.push(
                ...(await findDetailPages(
                    browser,
                    [...urls, ...navLinks, ...links],
                    prefix,
                    domain,
                    robotsRules,
                    takenPaths,
                )),
            );
        }
        log(`${domain}: capturing ${urls.length} page(s)`);

        for (const [index, url] of urls.entries()) {
            try {
                output.push(
                    await withTimeLimit(
                        capturePage(
                            browser,
                            blocker,
                            url,
                            index,
                            input,
                            robotsRules,
                            browserVersion,
                            prefix,
                        ),
                        PAGE_TIME_LIMIT,
                    ),
                );
            } catch (error) {
                // A stuck page leaves the browser waiting: a fresh one
                // takes the next page, and only this page fails.
                if (error instanceof TimeLimitError) {
                    await browser.close().catch(() => {});
                    ({ browser, channel } = await launchBrowser(
                        chromium,
                        log,
                        DENSITY,
                    ));
                }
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

    process.stdout.write(JSON.stringify({ pages: output }));
}

main().catch((error) => {
    log(`crashed: ${error.stack ?? error}`);
    process.exit(1);
});
