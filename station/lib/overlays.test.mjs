// @vitest-environment node
/**
 * overlays.test.mjs
 *
 * Tests which leftover layers fail a page with overlay_not_closed.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. coverOfScreen()    - clipped to the first screen
 * 2. blockingOverlays() - modals fail, headers and decoration pass
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import { blockingOverlays, coverOfScreen } from './overlays.mjs';

const VIEWPORT = { width: 1440, height: 900 };

const layer = (rect, extra = {}) => ({
    rect,
    zIndex: 10,
    pointerEvents: 'auto',
    hasText: true,
    label: 'div: Subscribe to our newsletter',
    ...extra,
});

// ──────────────────────────────────────────────
// 1. coverOfScreen()
// ──────────────────────────────────────────────
describe('coverOfScreen', () => {
    it('counts only the part inside the first screen', () => {
        const cover = coverOfScreen(
            { top: 450, left: 0, width: 1440, height: 2000 },
            VIEWPORT,
        );

        expect(cover).toBe(0.5);
    });

    it('is zero for a layer below the first screen', () => {
        expect(
            coverOfScreen(
                { top: 1000, left: 0, width: 400, height: 400 },
                VIEWPORT,
            ),
        ).toBe(0);
    });
});

// ──────────────────────────────────────────────
// 2. blockingOverlays()
// ──────────────────────────────────────────────
describe('blockingOverlays', () => {
    it('flags a centred modal', () => {
        const hits = blockingOverlays(
            [layer({ top: 150, left: 420, width: 600, height: 500 })],
            VIEWPORT,
        );

        expect(hits).toEqual([
            { label: 'div: Subscribe to our newsletter', cover: 0.23 },
        ]);
    });

    it('lets a small corner card through', () => {
        expect(
            blockingOverlays(
                [layer({ top: 700, left: 1080, width: 340, height: 180 })],
                VIEWPORT,
            ),
        ).toEqual([]);
    });

    it('lets the site header through', () => {
        expect(
            blockingOverlays(
                [layer({ top: 0, left: 0, width: 1440, height: 180 })],
                VIEWPORT,
            ),
        ).toEqual([]);
    });

    it('lets layers behind the page through', () => {
        expect(
            blockingOverlays(
                [
                    layer(
                        { top: 0, left: 0, width: 1440, height: 900 },
                        { zIndex: -1 },
                    ),
                ],
                VIEWPORT,
            ),
        ).toEqual([]);
    });

    it('lets click-through decoration without text through', () => {
        const glow = layer(
            { top: 0, left: 0, width: 1440, height: 900 },
            { pointerEvents: 'none', hasText: false },
        );

        expect(blockingOverlays([glow], VIEWPORT)).toEqual([]);
    });

    it('still flags a click-through layer that has text', () => {
        const banner = layer(
            { top: 0, left: 0, width: 1440, height: 900 },
            { pointerEvents: 'none' },
        );

        expect(blockingOverlays([banner], VIEWPORT)).toHaveLength(1);
    });
});
