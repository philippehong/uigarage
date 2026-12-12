/**
 * browse-url tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. buildHref()  - type in the path or query, fixed order, sites keep q
 * 2. toggleHref() - add and remove one value among several
 * 3. clearHref()  - per list, sites keep the search
 * 4. swatchStyle() - variable and fallback
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import {
    buildHref,
    clearHref,
    swatchStyle,
    toggleHref,
} from '@/lib/browse-url';
import type { LinkState } from '@/lib/browse-url';
import type { ActiveFilters } from '@/types/public';

const none: ActiveFilters = { industry: [], style: [], color: [], type: [] };
const empty: LinkState = { type: [], industry: [], style: [], color: [] };

// ──────────────────────────────────────────────
// 1. buildHref()
// ──────────────────────────────────────────────
describe('buildHref', () => {
    it('puts a single page type in the path on /pages', () => {
        expect(buildHref('pages', { ...empty, type: ['pricing'] })).toBe(
            '/pages/pricing',
        );
    });

    it('puts several page types in the query, sorted', () => {
        expect(
            buildHref('pages', { ...empty, type: ['pricing', 'about'] }),
        ).toBe('/pages?type=about,pricing');
    });

    it('keeps a fixed category order and sorted values', () => {
        expect(
            buildHref('pages', {
                ...empty,
                color: ['green', 'blue'],
                style: ['minimal'],
            }),
        ).toBe('/pages?style=minimal&color=blue,green');
    });

    it('adds the global search filters after the others', () => {
        expect(
            buildHref('pages', {
                ...empty,
                color: ['blue'],
                keyword: ['marquee'],
                site: ['stripe', 'linear'],
                section: ['hero'],
            }),
        ).toBe(
            '/pages?color=blue&site=linear,stripe&section=hero&keyword=marquee',
        );
    });

    it('keeps the word search and device on /pages', () => {
        expect(
            buildHref('pages', {
                ...empty,
                type: ['pricing'],
                q: 'free trial',
                device: 'mobile',
            }),
        ).toBe('/pages/pricing?q=free%20trial&device=mobile');
    });

    it('never puts a device on /sites', () => {
        expect(buildHref('sites', { ...empty, device: 'mobile' })).toBe(
            '/sites',
        );
    });

    it('keeps the type and search in the query on /sites', () => {
        expect(
            buildHref('sites', { ...empty, type: ['pricing'], q: 'acme co' }),
        ).toBe('/sites?type=pricing&q=acme%20co');
    });

    it('puts a single section type in the path on /sections', () => {
        expect(
            buildHref('sections', {
                ...empty,
                section: ['hero'],
                type: ['pricing'],
                device: 'mobile',
                sort: 'az',
            }),
        ).toBe('/sections/hero?type=pricing&device=mobile');
        expect(
            buildHref('sections', { ...empty, section: ['hero', 'cta'] }),
        ).toBe('/sections?section=cta,hero');
    });
});

// ──────────────────────────────────────────────
// 2. toggleHref()
// ──────────────────────────────────────────────
describe('buildHref sort', () => {
    it('writes A to Z on /pages and leaves Newest out', () => {
        expect(buildHref('pages', { ...empty, sort: 'az' })).toBe(
            '/pages?sort=az',
        );
        expect(buildHref('pages', { ...empty, sort: 'newest' })).toBe('/pages');
    });

    it('never adds a sort to /sites', () => {
        expect(buildHref('sites', { ...empty, sort: 'az' })).toBe('/sites');
    });
});

describe('toggleHref', () => {
    const active: ActiveFilters = {
        ...none,
        color: [{ slug: 'blue', name: 'Blue' }],
    };

    it('adds a value next to the picked ones', () => {
        expect(toggleHref('pages', active, 'color', 'green')).toBe(
            '/pages?color=blue,green',
        );
    });

    it('removes a picked value', () => {
        expect(toggleHref('pages', active, 'color', 'blue')).toBe('/pages');
    });

    it('keeps the search on /sites', () => {
        expect(toggleHref('sites', none, 'industry', 'fintech', 'pay')).toBe(
            '/sites?industry=fintech&q=pay',
        );
    });
});

// ──────────────────────────────────────────────
// 3. clearHref()
// ──────────────────────────────────────────────
describe('clearHref', () => {
    it('clears filters per list', () => {
        expect(clearHref('pages')).toBe('/pages');
        expect(clearHref('sites')).toBe('/sites');
        expect(clearHref('sites', 'stripe')).toBe('/sites?q=stripe');
        expect(clearHref('pages', null, 'tablet')).toBe('/pages?device=tablet');
    });
});

// ──────────────────────────────────────────────
// 4. swatchStyle()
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
