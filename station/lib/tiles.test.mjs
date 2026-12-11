// @vitest-environment node
/**
 * tiles.test.mjs
 *
 * Tests the tiled master capture.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. tileTargets()   - one scroll position per screen
 * 2. stitchLayout()  - tiles placed and cut to the page height
 * 3. heightMoved()   - 1% tolerance
 * 4. captureTiles()  - in Chromium: on-screen-only content is drawn,
 *                      a header that turns fixed is not repeated, a
 *                      video that never loaded on its own shows a frame
 * ---------------------------------------------------------
 *
 * Part 4 needs the Playwright Chromium; it is skipped where none is
 * installed (the pure parts still run everywhere).
 */

import { existsSync } from 'node:fs';
import { mkdtemp } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { chromium } from 'playwright';
import sharp from 'sharp';
import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import {
    captureTiles,
    heightMoved,
    stitchLayout,
    tileTargets,
} from './tiles.mjs';

// ──────────────────────────────────────────────
// 1. tileTargets()
// ──────────────────────────────────────────────
describe('tileTargets', () => {
    it('visits one position per screen until the height is covered', () => {
        expect(tileTargets(2000, 900)).toEqual([0, 900, 1800]);
    });

    it('needs one tile for a page shorter than the window', () => {
        expect(tileTargets(500, 900)).toEqual([0]);
    });
});

// ──────────────────────────────────────────────
// 2. stitchLayout()
// ──────────────────────────────────────────────
describe('stitchLayout', () => {
    it('places tiles where the browser really scrolled and cuts the last', () => {
        // Arrange: a 2,000 px page in a 900 px window at density 2. The
        // last scroll asked for 1800 but the browser stopped at 1100.
        const tiles = [
            { scrollY: 0, pixelHeight: 1800 },
            { scrollY: 900, pixelHeight: 1800 },
            { scrollY: 1100, pixelHeight: 1800 },
        ];

        // Act
        const placed = stitchLayout(tiles, 2000, 2);

        // Assert
        expect(placed).toEqual([
            { index: 0, top: 0, keep: 1800 },
            { index: 1, top: 1800, keep: 1800 },
            { index: 2, top: 2200, keep: 1800 },
        ]);
    });

    it('cuts tiles that reach past a capped height and drops ones below it', () => {
        const tiles = [
            { scrollY: 0, pixelHeight: 1800 },
            { scrollY: 900, pixelHeight: 1800 },
        ];

        expect(stitchLayout(tiles, 1000, 2)).toEqual([
            { index: 0, top: 0, keep: 1800 },
            { index: 1, top: 1800, keep: 200 },
        ]);
        expect(stitchLayout(tiles, 900, 2)).toEqual([
            { index: 0, top: 0, keep: 1800 },
        ]);
    });
});

// ──────────────────────────────────────────────
// 3. heightMoved()
// ──────────────────────────────────────────────
describe('heightMoved', () => {
    it('ignores small changes and flags growth over 1%', () => {
        expect(heightMoved(10000, 10050)).toBe(false);
        expect(heightMoved(10000, 10200)).toBe(true);
        expect(heightMoved(10000, 9800)).toBe(true);
    });
});

// ──────────────────────────────────────────────
// 4. captureTiles() in Chromium
// ──────────────────────────────────────────────
// The page rebuilds the GitHub "Product walkthrough" bug: a block far down
// paints red only while it is in the window (IntersectionObserver) and is
// white again otherwise. A header turns fixed once the page scrolls.
const PAGE = `<!doctype html><html><body style="margin:0;background:#fff">
<header id="bar" style="height:60px;background:#00f;width:100%"></header>
<div style="height:1500px"></div>
<div id="lazy" style="height:300px;background:#fff"></div>
<div style="height:1400px"></div>
<script>
const lazy = document.getElementById('lazy');
new IntersectionObserver(([entry]) => {
    lazy.style.background = entry.isIntersecting ? '#f00' : '#fff';
}).observe(lazy);
addEventListener('scroll', () => {
    const bar = document.getElementById('bar');
    bar.style.position = scrollY > 0 ? 'fixed' : 'static';
    bar.style.top = '0';
});
</script></body></html>`;

const hasChromium = existsSync(chromium.executablePath());

describe.skipIf(!hasChromium)('captureTiles in Chromium', () => {
    let browser;
    beforeAll(async () => {
        browser = await chromium.launch();
    });
    afterAll(async () => {
        await browser?.close();
    });

    // Mean colour of a band of the master, in CSS px rows. The band is
    // cut to its own buffer first: sharp's stats() reads the whole input
    // and ignores an extract() chained before it.
    const bandColor = async (file, top, height) => {
        const band = await sharp(file)
            .extract({ left: 0, top, width: 400, height })
            .png()
            .toBuffer();
        const { channels } = await sharp(band).stats();
        return channels.slice(0, 3).map((channel) => Math.round(channel.mean));
    };

    it('draws on-screen-only content and shows the fixed header once', async () => {
        // Arrange
        const page = await browser.newPage({
            viewport: { width: 400, height: 600 },
            deviceScaleFactor: 1,
        });
        await page.setContent(PAGE);
        const file = join(await mkdtemp(join(tmpdir(), 'uig-tiles-')), 'm.png');

        // Act
        await captureTiles(page, 400, 3260, 1, file);
        await page.close();

        // Assert: the size is exact, the lazy block is red (not white),
        // and the header is blue at the top only, not over later tiles.
        const meta = await sharp(file).metadata();
        expect([meta.width, meta.height]).toEqual([400, 3260]);
        expect(await bandColor(file, 1600, 200)).toEqual([255, 0, 0]);
        expect(await bandColor(file, 10, 40)).toEqual([0, 0, 255]);
        expect(await bandColor(file, 610, 40)).toEqual([255, 255, 255]);
        expect(await bandColor(file, 1210, 40)).toEqual([255, 255, 255]);
    }, 30000);

    // GitHub's walkthrough is a <video preload="metadata"> with no poster
    // that only plays on a click. A capture shows nothing there unless the
    // video is made to load. The clip is recorded in the browser (a red
    // canvas as WebM) so the test needs no fixture file or H.264 codec.
    const recordRedClip = async () => {
        const page = await browser.newPage();
        const dataUrl = await page.evaluate(async () => {
            const canvas = document.createElement('canvas');
            canvas.width = 64;
            canvas.height = 64;
            const context = canvas.getContext('2d');
            const recorder = new MediaRecorder(canvas.captureStream(30), {
                mimeType: 'video/webm',
            });
            const parts = [];
            recorder.ondataavailable = (event) => parts.push(event.data);
            const stopped = new Promise(
                (resolve) => (recorder.onstop = resolve),
            );
            recorder.start();
            for (let frame = 0; frame < 10; frame++) {
                context.fillStyle = '#f00';
                context.fillRect(0, 0, 64, 64);
                await new Promise((resolve) => setTimeout(resolve, 30));
            }
            recorder.stop();
            await stopped;
            const blob = new Blob(parts, { type: 'video/webm' });
            return await new Promise((resolve) => {
                const reader = new FileReader();
                reader.onload = () => resolve(reader.result);
                reader.readAsDataURL(blob);
            });
        });
        await page.close();
        return dataUrl;
    };

    it('loads a video that would stay blank and draws its first frame', async () => {
        // Arrange: the video sits on the second screen and never loads by
        // itself (preload none, no poster, no autoplay).
        const clip = await recordRedClip();
        const page = await browser.newPage({
            viewport: { width: 400, height: 600 },
            deviceScaleFactor: 1,
        });
        await page.setContent(`<!doctype html><html><body style="margin:0;background:#fff">
<div style="height:700px"></div>
<video preload="none" muted playsinline src="${clip}"
    style="display:block;width:400px;height:300px;object-fit:fill"></video>
<div style="height:600px"></div></body></html>`);
        const file = join(await mkdtemp(join(tmpdir(), 'uig-tiles-')), 'v.png');

        // Act
        await captureTiles(page, 400, 1600, 1, file);
        await page.close();

        // Assert: the video band is red, not the white page behind it.
        const [red, green, blue] = await bandColor(file, 750, 200);
        expect(red).toBeGreaterThan(200);
        expect(green).toBeLessThan(60);
        expect(blue).toBeLessThan(60);
    }, 30000);
});
