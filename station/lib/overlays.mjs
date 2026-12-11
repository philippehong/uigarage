/**
 * overlays.mjs
 *
 * Decides whether a pop-up still covers the first screen after the page
 * was cleaned up. Such a page fails with overlay_not_closed instead of
 * being saved with a modal over the hero.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. OVERLAY           - thresholds
 * 2. coverOfScreen()   - share of the first screen a box covers
 * 3. blockingOverlays() - candidates that still block the page
 * ---------------------------------------------------------
 *
 * The in-page half, findOverlayCandidates(), lives in measure.mjs and
 * returns the plain objects this file reads.
 * Used by: station/capture.mjs (openPage)
 */

// ──────────────────────────────────────────────
// 1. OVERLAY
// ──────────────────────────────────────────────
// 15% of the first screen is about a cookie card in a corner; a real modal
// covers far more. Top bars are the site's own header, never a pop-up.
export const OVERLAY = {
    minCover: 0.15,
    topBarMaxTop: 2,
    topBarMaxHeight: 200,
    topBarMinWidthShare: 0.8,
};

// ──────────────────────────────────────────────
// 2. coverOfScreen()
// ──────────────────────────────────────────────
export function coverOfScreen(rect, viewport) {
    const width = Math.max(
        0,
        Math.min(rect.left + rect.width, viewport.width) -
            Math.max(rect.left, 0),
    );
    const height = Math.max(
        0,
        Math.min(rect.top + rect.height, viewport.height) -
            Math.max(rect.top, 0),
    );
    return (width * height) / (viewport.width * viewport.height);
}

// ──────────────────────────────────────────────
// 3. blockingOverlays()
// ──────────────────────────────────────────────
// A candidate is { rect: {top, left, width, height}, zIndex, pointerEvents,
// hasText, label }. Skipped: top bars, layers behind the page (negative
// z-index), and click-through layers with no text, which are decoration
// (a gradient or grain) rather than a pop-up.
export function blockingOverlays(candidates, viewport) {
    return candidates
        .filter((candidate) => {
            const { rect } = candidate;
            const isTopBar =
                rect.top <= OVERLAY.topBarMaxTop &&
                rect.height < OVERLAY.topBarMaxHeight &&
                rect.width >= viewport.width * OVERLAY.topBarMinWidthShare;
            if (isTopBar) return false;
            if (candidate.zIndex < 0) return false;
            if (candidate.pointerEvents === 'none' && !candidate.hasText) {
                return false;
            }
            return true;
        })
        .map((candidate) => ({
            label: candidate.label,
            cover:
                Math.round(coverOfScreen(candidate.rect, viewport) * 100) / 100,
        }))
        .filter((hit) => hit.cover > OVERLAY.minCover);
}
