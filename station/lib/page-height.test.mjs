/**
 * page-height.test.mjs
 *
 * The height the station shoots, and the cut flag.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. shotHeight() - normal page, long page, page past the cut
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import { MAX_PAGE_HEIGHT, shotHeight } from './page-height.mjs';

// ──────────────────────────────────────────────
// 1. shotHeight()
// ──────────────────────────────────────────────
describe('shotHeight', () => {
    it('shoots a normal page whole', () => {
        expect(shotHeight(5200)).toEqual({ height: 5200, truncated: false });
    });

    it('shoots a long page whole, past the old 16,000 limit', () => {
        // Stripe Payments on a phone
        expect(shotHeight(27000)).toEqual({ height: 27000, truncated: false });
    });

    it('cuts a page past the limit and flags it', () => {
        expect(shotHeight(MAX_PAGE_HEIGHT + 1)).toEqual({
            height: MAX_PAGE_HEIGHT,
            truncated: true,
        });
    });
});
