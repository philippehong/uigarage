/**
 * browse-url
 *
 * Builds the browse list links for filter changes, so every filter is a
 * plain link that works without JavaScript and renders on the server.
 * Each category holds several values (spec 004), written as a comma
 * list: /pages?color=blue,green.
 *
 * On /pages a single page type lives in the path (/pages/pricing), which
 * is a real landing page; two or more go in the query. /sites always
 * keeps the type in the query, and also keeps the search text.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types        - the link state
 * 2. buildHref()  - state to URL, in a fixed order
 * 3. toggleHref() - add or remove one value
 * 4. clearHref()  - the list with no filters
 * 5. swatchStyle() - inline colour for a colour filter swatch
 * ---------------------------------------------------------
 *
 * Used by: components/public/filter-bar.tsx, pages/pages/index.tsx,
 * pages/sites/index.tsx
 */

import type { ActiveFilters, BrowseTarget, FilterKey } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
export type FilterName = FilterKey | 'type';

const ORDER: FilterName[] = ['type', 'industry', 'style', 'color'];

export type LinkState = Record<FilterName, string[]> & { q?: string | null };

export function stateOf(active: ActiveFilters, q?: string | null): LinkState {
    return {
        type: active.type.map((item) => item.slug),
        industry: active.industry.map((item) => item.slug),
        style: active.style.map((item) => item.slug),
        color: active.color.map((item) => item.slug),
        q: q ?? null,
    };
}

// ──────────────────────────────────────────────
// 2. buildHref()
// ──────────────────────────────────────────────
// Values are sorted, so the same choice always gives the same URL
// whatever order a person clicked in. The page number is dropped on
// purpose: a new filter starts at page 1.
export function buildHref(target: BrowseTarget, state: LinkState): string {
    const types = [...state.type].sort();
    const typeInPath = target === 'pages' && types.length === 1;
    const base = typeInPath
        ? `/pages/${encodeURIComponent(types[0])}`
        : `/${target}`;
    const parts: string[] = [];

    for (const name of ORDER) {
        const values = [...state[name]].sort();

        if (values.length === 0 || (name === 'type' && typeInPath)) {
            continue;
        }

        parts.push(`${name}=${values.map(encodeURIComponent).join(',')}`);
    }

    if (target === 'sites' && state.q) {
        parts.push(`q=${encodeURIComponent(state.q)}`);
    }

    return parts.length > 0 ? `${base}?${parts.join('&')}` : base;
}

// ──────────────────────────────────────────────
// 3. toggleHref()
// ──────────────────────────────────────────────
// The link behind a value in a filter menu, or behind an active tag's x:
// picked values come off, others go on.
export function toggleHref(
    target: BrowseTarget,
    active: ActiveFilters,
    name: FilterName,
    slug: string,
    q?: string | null,
): string {
    const state = stateOf(active, q);
    const values = state[name];

    state[name] = values.includes(slug)
        ? values.filter((value) => value !== slug)
        : [...values, slug];

    return buildHref(target, state);
}

// ──────────────────────────────────────────────
// 4. clearHref()
// ──────────────────────────────────────────────
// Clears the filters. On /sites the search stays unless asked otherwise,
// because a person who typed "stripe" rarely means to lose it.
export function clearHref(
    target: BrowseTarget = 'pages',
    q?: string | null,
): string {
    return buildHref(target, {
        type: [],
        industry: [],
        style: [],
        color: [],
        q: q ?? null,
    });
}

// ──────────────────────────────────────────────
// 5. swatchStyle()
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
