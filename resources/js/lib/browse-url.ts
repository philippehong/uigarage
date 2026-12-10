/**
 * browse-url
 *
 * Builds browse list links for filter changes, so every filter is a plain
 * link that works without JavaScript and renders on the server. The page
 * type lives in the path (/pages/pricing), the rest in the query string.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. browseHref()  - the list URL with one filter set or removed
 * 2. clearHref()   - the list URL with no filters
 * 3. swatchStyle() - inline colour for a colour filter swatch
 * ---------------------------------------------------------
 *
 * Used by: components/public/filter-bar.tsx, pages/pages/index.tsx
 */

import type { ActiveFilters, FilterKey } from '@/types/public';

const ORDER: FilterKey[] = ['industry', 'style', 'color'];

// ──────────────────────────────────────────────
// 1. browseHref()
// ──────────────────────────────────────────────
// The page number is dropped on purpose: a new filter starts at page 1,
// or a person could land on an empty page 5. Keys keep a fixed order so
// the same filters always give the same URL.
export function browseHref(
    active: ActiveFilters,
    key: FilterKey | 'type',
    slug: string | null,
): string {
    const type = key === 'type' ? slug : (active.type?.slug ?? null);
    const base = type ? `/pages/${encodeURIComponent(type)}` : '/pages';
    const params = new URLSearchParams();

    for (const name of ORDER) {
        const value = name === key ? slug : (active[name]?.slug ?? null);

        if (value) {
            params.set(name, value);
        }
    }

    const query = params.toString();

    return query ? `${base}?${query}` : base;
}

// ──────────────────────────────────────────────
// 2. clearHref()
// ──────────────────────────────────────────────
export function clearHref(): string {
    return '/pages';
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
