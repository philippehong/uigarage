/**
 * tiles.mjs
 *
 * Full-page masters built one screen at a time. Each tile is taken while
 * that part of the page is really in the window, so content that only
 * renders on screen (IntersectionObserver widgets, virtualised lists,
 * video and canvas players) is drawn, not blank.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings          - settle time, growth tolerance
 * 2. tileTargets()     - the scroll positions to visit
 * 3. stitchLayout()    - where each tile goes, cut to the page height
 *    heightMoved()     - did the page grow or shrink while we scrolled
 * 4. scrollAndSettle() - in-page: scroll, load idle videos, finish
 *                       reveals, hide repeats
 * 5. captureTiles()    - scroll, screenshot, stitch with sharp
 * ---------------------------------------------------------
 *
 * Why tiles: one full-page screenshot renders the page in a single pass
 * from the top, after the scroll is over, so on-screen-only content is
 * gone again. A header that becomes fixed on scroll would repeat in every
 * tile, so fixed layers are hidden and sticky ones made static from the
 * second tile on.
 *
 * Used by: station/capture.mjs (capturePage)
 * Tests: station/lib/tiles.test.mjs
 */

import sharp from 'sharp';

// ──────────────────────────────────────────────
// 1. Settings
// ──────────────────────────────────────────────
// SETTLE_MS is waited twice per tile: once for reveal animations to start
// and once for script-driven ones to end. GROWTH_SHARE is how much the
// page height may change while scrolling before the cut lines are measured
// again (1%, as in the prototype).
// VIDEO_WAIT_MS (videoWaitMs) caps the wait for videos on one screen to load a frame.
export const TILES = {
    settleMs: 150,
    growthShare: 0.01,
    videoWaitMs: 3000,
};

// ──────────────────────────────────────────────
// 2. tileTargets()
// ──────────────────────────────────────────────
// One scroll position per screen, from the top, until the capture height
// is covered. The last one may lie past the end of the page; the browser
// then stops short and captureTiles() reads where it really is.
export function tileTargets(height, viewportHeight) {
    const targets = [];
    for (let top = 0; top < height; top += viewportHeight) {
        targets.push(top);
    }
    return targets;
}

// ──────────────────────────────────────────────
// 3. stitchLayout()
// ──────────────────────────────────────────────
// `tiles` are { scrollY, pixelHeight } in shot order. Returns where each
// tile goes in the master (device px) and how many rows of it to keep, so
// nothing reaches past the capture height. A tile starting at or below
// the bottom is dropped. Later tiles are drawn over earlier ones, so the
// overlap left by the last, short scroll shows the fresher pixels.
export function stitchLayout(tiles, height, density) {
    const totalHeight = Math.round(height * density);
    const placed = [];
    for (const [index, tile] of tiles.entries()) {
        const top = Math.round(tile.scrollY * density);
        const room = totalHeight - top;
        if (room <= 0) continue;
        placed.push({ index, top, keep: Math.min(room, tile.pixelHeight) });
    }
    return placed;
}

export function heightMoved(before, after) {
    return Math.abs(after - before) > TILES.growthShare * before;
}

// ──────────────────────────────────────────────
// 4. scrollAndSettle()
// ──────────────────────────────────────────────
// Runs in the page (self-contained). Scrolls, finishes the reveal
// animations it can, and from the second tile on hides fixed layers and
// un-sticks sticky ones. This runs after every scroll because many headers
// only become fixed once the page has scrolled, or are re-rendered.
// opacity is used, not visibility: a child can override visibility, but
// not its parent's opacity. A fixed element taller than the window is a
// scroll wrapper that holds the page, so it is kept.
//
// Videos: many sites ship a <video preload="metadata"> (or "none") with no
// poster that only plays on a click or when motion is allowed. We capture
// with reduced motion, so such a video never loads a frame and its box is
// blank (the GitHub "Product walkthrough"). Each video on screen that has
// no frame yet is told to load, and we wait for its first frame.
export async function scrollAndSettle({
    target,
    hide,
    settleMs,
    videoWaitMs = 3000,
}) {
    const pause = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
    window.scrollTo(0, target);
    await pause(settleMs);

    // HAVE_CURRENT_DATA (2) means a frame can be drawn. A video that has
    // failed (unsupported codec) is skipped: loading it again cannot help.
    const idleVideos = [...document.querySelectorAll('video')].filter(
        (video) => {
            const box = video.getBoundingClientRect();
            return (
                video.readyState < 2 &&
                !video.error &&
                box.height > 0 &&
                box.bottom > 0 &&
                box.top < innerHeight
            );
        },
    );
    if (idleVideos.length) {
        await Promise.race([
            Promise.all(
                idleVideos.map(
                    (video) =>
                        new Promise((resolve) => {
                            video.addEventListener('loadeddata', resolve, {
                                once: true,
                            });
                            video.addEventListener('error', resolve, {
                                once: true,
                            });
                            video.preload = 'auto';
                            video.load();
                        }),
                ),
            ),
            pause(videoWaitMs),
        ]);
    }
    for (const animation of document.getAnimations?.() ?? []) {
        try {
            animation.finish();
        } catch {
            // An endless animation cannot finish; it is left running.
        }
    }
    await pause(settleMs);

    if (hide) {
        for (const element of document.querySelectorAll('body *')) {
            const position = getComputedStyle(element).position;
            if (
                position === 'fixed' &&
                element.getBoundingClientRect().height < 1.5 * innerHeight
            ) {
                element.style.setProperty('opacity', '0', 'important');
            } else if (position === 'sticky') {
                element.style.setProperty('position', 'static', 'important');
            }
        }
        await pause(30);
    }

    return scrollY;
}

// ──────────────────────────────────────────────
// 5. captureTiles()
// ──────────────────────────────────────────────
// Writes a cssWidth x height CSS px master at `density` to `file`, the same
// size screenshotTall() makes, and scrolls back to the top afterwards.
export async function captureTiles(page, cssWidth, height, density, file) {
    const viewportHeight = page.viewportSize().height;
    const shots = [];

    for (const [index, target] of tileTargets(
        height,
        viewportHeight,
    ).entries()) {
        const scrollY = await page.evaluate(scrollAndSettle, {
            target,
            hide: index > 0,
            settleMs: TILES.settleMs,
            videoWaitMs: TILES.videoWaitMs,
        });
        const buffer = await page.screenshot({
            type: 'png',
            animations: 'disabled',
            caret: 'hide',
        });
        const { height: pixelHeight } = await sharp(buffer).metadata();
        shots.push({ buffer, scrollY, pixelHeight });
    }
    await page.evaluate(() => scrollTo(0, 0));

    const composites = [];
    for (const { index, top, keep } of stitchLayout(shots, height, density)) {
        const shot = shots[index];
        const input =
            keep < shot.pixelHeight
                ? await sharp(shot.buffer)
                      .extract({
                          left: 0,
                          top: 0,
                          width: cssWidth * density,
                          height: keep,
                      })
                      .png()
                      .toBuffer()
                : shot.buffer;
        composites.push({ input, top, left: 0 });
    }

    await sharp({
        create: {
            width: cssWidth * density,
            height: Math.round(height * density),
            channels: 4,
            background: { r: 255, g: 255, b: 255, alpha: 1 },
        },
        limitInputPixels: false,
    })
        .composite(composites)
        .png({ compressionLevel: 9 })
        .toFile(file);
}
