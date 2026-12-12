/**
 * page-height
 *
 * How tall the station shoots a page. Very long pages are cut at
 * MAX_PAGE_HEIGHT so one website cannot run for ever or send a master
 * too big to upload. A cut page is flagged so review can warn.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. MAX_PAGE_HEIGHT - the cut, in CSS px
 * 2. shotHeight()    - the height to shoot, and whether the page was cut
 * 3. isEndless()     - the page keeps growing as you scroll (endless list)
 * ---------------------------------------------------------
 *
 * Used by: station/capture.mjs
 * Tests: station/lib/page-height.test.mjs
 */

// ──────────────────────────────────────────────
// 1. MAX_PAGE_HEIGHT
// ──────────────────────────────────────────────
// Was 16,000 until 2026-12-11, from when one big screenshot broke past
// about 16,000 device px. The station now shoots in tiles, and publishing
// scales very tall images down, so 40,000 fits long product pages
// (Stripe Payments on a phone is about 27,000). At 2x a desktop master
// that tall is about 70 MB, under the 100 MB upload limit.
export const MAX_PAGE_HEIGHT = 40000;

// ──────────────────────────────────────────────
// 2. shotHeight()
// ──────────────────────────────────────────────
// Example: shotHeight(52000) is { height: 40000, truncated: true }.
export function shotHeight(fullHeight) {
    return {
        height: Math.min(fullHeight, MAX_PAGE_HEIGHT),
        truncated: fullHeight > MAX_PAGE_HEIGHT,
    };
}

// ──────────────────────────────────────────────
// 3. isEndless()
// ──────────────────────────────────────────────
// framer.com/community/gallery is 5,227 px when it opens and grows to
// 22,856 px as you scroll, loading more cards and removing the ones you
// passed. Lazy images add a little height; an endless list adds screens.
// Example: isEndless(5227, 14009, 900) is true, isEndless(5227, 5600, 900)
// is false.
export function isEndless(startHeight, currentHeight, viewportHeight) {
    return currentHeight > startHeight + 2 * viewportHeight;
}
