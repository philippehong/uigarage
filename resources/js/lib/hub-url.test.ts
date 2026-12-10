/**
 * hub-url tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. hubHref()     - set, replace, remove, fixed order
 * 2. swatchStyle() - variable and fallback
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import { hubHref, swatchStyle } from '@/lib/hub-url';
import type { ActiveFilters } from '@/types/public';

const none: ActiveFilters = {
    industry: null,
    style: null,
    color: null,
    device: null,
};

// ──────────────────────────────────────────────
// 1. hubHref()
// ──────────────────────────────────────────────
describe('hubHref', () => {
    it('adds a filter to a clean hub', () => {
        expect(hubHref('/sections/hero', none, 'style', 'minimal')).toBe(
            '/sections/hero?style=minimal',
        );
    });

    it('keeps other filters in a fixed order and replaces the changed one', () => {
        const active: ActiveFilters = {
            ...none,
            device: { slug: 'mobile', name: 'Mobile' },
            style: { slug: 'dark', name: 'Dark' },
        };

        expect(hubHref('/sections', active, 'style', 'minimal')).toBe(
            '/sections?style=minimal&device=mobile',
        );
    });

    it('removes a filter and gives the bare hub when none are left', () => {
        const active: ActiveFilters = {
            ...none,
            color: { slug: 'blue', name: 'Blue' },
        };

        expect(hubHref('/sections', active, 'color', null)).toBe('/sections');
    });
});

// ──────────────────────────────────────────────
// 2. swatchStyle()
// ──────────────────────────────────────────────
describe('swatchStyle', () => {
    it('reads the swatch CSS variable, or falls back to the sunken surface', () => {
        expect(swatchStyle('sw-blue')).toEqual({
            backgroundColor: 'var(--color-sw-blue)',
        });
        expect(swatchStyle(null)).toEqual({
            backgroundColor: 'var(--color-surface-sunken)',
        });
    });
});
