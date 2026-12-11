/**
 * full-page-image tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. stitchPlan()       - full size, tile positions, shrink to fit
 * 2. fullPageFileName() - safe, readable file names
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import {
    MAX_AREA,
    MAX_SIDE,
    fullPageFileName,
    stitchPlan,
} from '@/lib/full-page-image';
import type { PageDevice } from '@/types/public';

const device: PageDevice = {
    device: 'desktop',
    label: 'Desktop',
    width: 1440,
    height: 4000,
    tiles: [
        { src: '/t1.webp', top: 0, height: 3000 },
        { src: '/t2.webp', top: 3000, height: 1000 },
    ],
};

// ──────────────────────────────────────────────
// 1. stitchPlan()
// ──────────────────────────────────────────────
describe('stitchPlan', () => {
    it('keeps full resolution when the page fits', () => {
        const plan = stitchPlan(device, 1440);

        expect(plan.width).toBe(1440);
        expect(plan.height).toBe(4000);
        expect(plan.draws).toEqual([
            { src: '/t1.webp', y: 0, height: 3000 },
            { src: '/t2.webp', y: 3000, height: 1000 },
        ]);
    });

    it('turns CSS px into image px for 2x tiles, then shrinks to fit', () => {
        const plan = stitchPlan(device, 2880);

        expect(plan.width * plan.height).toBeLessThanOrEqual(MAX_AREA);
        expect(plan.height).toBeLessThanOrEqual(MAX_SIDE);
        // Same proportions as the page, and tiles still meet edge to edge.
        expect(plan.height / plan.width).toBeCloseTo(4000 / 1440, 2);
        expect(plan.draws[1].y).toBe(plan.draws[0].height);
    });
});

// ──────────────────────────────────────────────
// 2. fullPageFileName()
// ──────────────────────────────────────────────
describe('fullPageFileName', () => {
    it('makes a lowercase dashed name', () => {
        expect(fullPageFileName('GitHub home page', 'desktop')).toBe(
            'github-home-page-desktop.png',
        );
        expect(fullPageFileName('Acme / Pricing!', 'mobile')).toBe(
            'acme-pricing-mobile.png',
        );
    });
});
