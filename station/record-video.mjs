#!/usr/bin/env node
/**
 * record-video.mjs
 *
 * Records one page's scroll video from the command line, to try the
 * recorder on any site before it joins the capture run.
 *
 *   node station/record-video.mjs https://linear.app/ --out /tmp/videos
 *   node station/record-video.mjs https://stripe.com/payments --speed 1200
 *
 * Writes <out>/<host><path>.mp4 and a .json next to it with the duration
 * and the chapters (one per section found on the page).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. readArgs()    - URL, output folder, speed, frame rate
 * 2. openLive()    - open the page with ads, chats and consent handled,
 *                    warm it up so lazy content loads, back to the top
 * 3. sectionTops() - the station's section blocks, named by heading
 * 4. main()        - start Chrome, record, write the files
 * ---------------------------------------------------------
 *
 * Unlike capture.mjs, nothing is frozen here: animations, sticky headers
 * and videos stay live, because the video should look like a visit.
 *
 * Uses: lib/scroll-video.mjs, lib/browser.mjs, lib/blocking.mjs,
 *       lib/consent.mjs, lib/measure.mjs
 */

import { mkdir, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { parseArgs } from 'node:util';
import { chromium } from 'playwright';
import { attachBlocking, loadBlocker } from './lib/blocking.mjs';
import { launchBrowser } from './lib/browser.mjs';
import { attachConsent } from './lib/consent.mjs';
import { dismissOverlays, findBlocks } from './lib/measure.mjs';
import { recordScrollVideo, SCROLL_VIDEO } from './lib/scroll-video.mjs';

const log = (message) => process.stderr.write(`[video] ${message}\n`);
const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const CACHE_DIR = fileURLToPath(new URL('./.cache', import.meta.url));
const DENSITY = 2;

// ──────────────────────────────────────────────
// 1. readArgs()
// ──────────────────────────────────────────────
function readArgs() {
    const { values, positionals } = parseArgs({
        allowPositionals: true,
        options: {
            out: { type: 'string', default: 'storage/app/scroll-videos' },
            speed: { type: 'string' },
            fps: { type: 'string' },
        },
    });
    if (positionals.length !== 1) {
        log(
            'Usage: node station/record-video.mjs <url> [--out dir] [--speed px/s] [--fps n]',
        );
        process.exit(1);
    }
    const settings = {};
    if (values.speed) settings.speed = Number(values.speed);
    if (values.fps) settings.fps = Number(values.fps);
    return { url: positionals[0], out: values.out, settings };
}

// ──────────────────────────────────────────────
// 2. openLive()
// ──────────────────────────────────────────────
// Same clean-up as a capture (blocked ads and chats, refused consent,
// hidden cookie banners), then one slow pass down the page so lazy
// images and on-scroll content load before the real take. Without it the
// video would show empty boxes filling in as it scrolls.
async function openLive(page, url, blocker) {
    if (blocker) {
        await attachBlocking(page, blocker).catch((error) =>
            log(`blocking off (${error.message})`),
        );
    }
    const consent = await attachConsent(page).catch(() => null);

    await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 45000 });
    await consent?.injectAll();
    await page
        .waitForLoadState('networkidle', { timeout: 15000 })
        .catch(() => log('network never went idle'));
    await consent?.waitForDone();
    await page.evaluate(dismissOverlays);

    const viewportHeight = page.viewportSize().height;
    for (let step = 0; step < 60; step++) {
        const atBottom = await page.evaluate((distance) => {
            window.scrollBy({ top: distance, behavior: 'instant' });
            return (
                scrollY + innerHeight >=
                document.documentElement.scrollHeight - 2
            );
        }, viewportHeight * 0.8);
        await wait(250);
        if (atBottom) break;
    }
    await page
        .waitForLoadState('networkidle', { timeout: 8000 })
        .catch(() => {});
    await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
    // Let the hero settle back (some sites replay their intro on return).
    await wait(1500);
}

// ──────────────────────────────────────────────
// 3. sectionTops()
// ──────────────────────────────────────────────
// The capture run will pass its reviewed sections instead. Here the
// station's own block finder stands in, each named by its first heading.
async function sectionTops(page) {
    const blocks = await page.evaluate(findBlocks).catch(() => []);
    return blocks.map((block, index) => ({
        name: block.headings?.[0]?.slice(0, 60) || `Section ${index + 1}`,
        top: Math.round(block.rect.y),
    }));
}

// ──────────────────────────────────────────────
// 4. main()
// ──────────────────────────────────────────────
async function main() {
    const { url, out, settings } = readArgs();
    const target = new URL(url);
    const slug = `${target.hostname}${target.pathname}`
        .replace(/\/+$/, '')
        .replace(/[^a-z0-9.-]+/gi, '-');
    await mkdir(out, { recursive: true });

    const { browser, channel } = await launchBrowser(chromium, log, DENSITY);
    const blocker = await loadBlocker(CACHE_DIR).catch((error) => {
        log(`ad blocking off: ${error.message}`);
        return null;
    });

    try {
        const context = await browser.newContext({
            viewport: { width: 1440, height: 900 },
            deviceScaleFactor: DENSITY,
        });
        const page = await context.newPage();
        await openLive(page, url, blocker);
        const sections = await sectionTops(page);

        const file = join(out, `${slug}.mp4`);
        const video = await recordScrollVideo(page, file, {
            sections,
            settings,
            log,
        });
        const summary = {
            url,
            browser: `${channel} ${browser.version()}`,
            settings: { ...SCROLL_VIDEO, ...settings },
            ...video,
        };
        await writeFile(
            join(out, `${slug}.json`),
            JSON.stringify(summary, null, 2),
        );
        log(
            `saved ${file} (${video.duration} s, ${video.chapters.length} chapters)`,
        );
    } finally {
        await browser.close();
    }
}

main().catch((error) => {
    log(`failed: ${error.stack ?? error}`);
    process.exit(1);
});
