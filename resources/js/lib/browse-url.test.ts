/**
 * browse-url tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. browseHref()  - set, replace, remove, type in the path, fixed order
 * 2. swatchStyle() - variable and fallback
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import { browseHref, clearHref, swatchStyle } from '@/lib/browse-url';
import type { ActiveFilters } from '@/types/public';

const none: ActiveFilters = {
    industry: null,
    style: null,
    color: null,
    type: null,
};

// ──────────────────────────────────────────────
// 1. browseHref()
// ──────────────────────────────────────────────
describe('browseHref', () => {
    it('adds a query filter to the clean list', () => {
        expect(browseHref(none, 'industry', 'fintech')).toBe(
            '/pages?industry=fintech',
        );
    });

    it('puts the page type in the path', () => {
        expect(browseHref(none, 'type', 'pricing')).toBe('/pages/pricing');
    });

    it('keeps the type and other filters in a fixed order', () => {
        const active: ActiveFilters = {
            ...none,
            type: { slug: 'pricing', name: 'Pricing' },
            color: { slug: 'blue', name: 'Blue' },
        };

        expect(browseHref(active, 'style', 'minimal')).toBe(
            '/pages/pricing?style=minimal&color=blue',
        );
    });

    it('removes a filter with null', () => {
        const active: ActiveFilters = {
            ...none,
            type: { slug: 'home', name: 'Home' },
            style: { slug: 'dark', name: 'Dark' },
        };

        expect(browseHref(active, 'style', null)).toBe('/pages/home');
        expect(browseHref(active, 'type', null)).toBe('/pages?style=dark');
    });

    it('clears everything', () => {
        expect(clearHref()).toBe('/pages');
    });
});

// ──────────────────────────────────────────────
// 2. swatchStyle()
// ──────────────────────────────────────────────
describe('swatchStyle', () => {
    it('uses the theme variable', () => {
        expect(swatchStyle('sw-blue')).toEqual({
            backgroundColor: 'var(--color-sw-blue)',
        });
    });

    it('falls back to the sunken surface', () => {
        expect(swatchStyle(null)).toEqual({
            backgroundColor: 'var(--color-surface-sunken)',
        });
    });
});
