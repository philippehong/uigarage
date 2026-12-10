/**
 * hub-url
 *
 * Builds hub links for filter changes, so every filter is a plain link
 * that works without JavaScript and renders on the server.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. hubHref()     - the hub URL with one filter set or removed
 * 2. clearHref()   - the hub URL with no filters
 * 3. swatchStyle() - inline colour for a colour filter swatch
 * ---------------------------------------------------------
 *
 * Used by: components/public/filter-bar.tsx, pages/sections/*.tsx
 */

import type { ActiveFilters, FilterKey } from '@/types/public';

const ORDER: FilterKey[] = ['industry', 'style', 'color', 'device'];

// ──────────────────────────────────────────────
// 1. hubHref()
// ──────────────────────────────────────────────
// The page number is dropped on purpose: a new filter starts at page 1,
// or a person could land on an empty page 5. Keys keep a fixed order so
// the same filters always give the same URL.
export function hubHref(
    baseUrl: string,
    active: ActiveFilters,
    key: FilterKey,
    slug: string | null,
): string {
    const params = new URLSearchParams();

    for (const name of ORDER) {
        const value = name === key ? slug : (active[name]?.slug ?? null);

        if (value) {
            params.set(name, value);
        }
    }

    const query = params.toString();

    return query ? `${baseUrl}?${query}` : baseUrl;
}

// ──────────────────────────────────────────────
// 2. clearHref()
// ──────────────────────────────────────────────
export function clearHref(baseUrl: string): string {
    return baseUrl;
}

// ──────────────────────────────────────────────
// 3. swatchStyle()
// ──────────────────────────────────────────────
// Swatch names come from the database ("sw-blue"), so the colour is set
// inline from the CSS variable. A Tailwind class built at runtime would
// not exist in the compiled CSS.
export function swatchStyle(swatch: string | null | undefined): {
    backgroundColor: string;
} {
    return {
        backgroundColor: swatch
            ? `var(--color-${swatch})`
            : 'var(--color-surface-sunken)',
    };
}
