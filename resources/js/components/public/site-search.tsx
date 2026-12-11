/**
 * SiteSearch
 *
 * The site search box: a search icon, the field, a "/" key hint and a
 * Search button, all in one pill (DESIGN.md search fields). Used big in
 * the home hero and small in the top bar of every other page. It always
 * searches /sites (name, domain, description, industry), keeping any
 * filters picked on /sites.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Sizes      - nav (40 px), normal (48 px) and hero (68 px)
 * 2. SiteSearch - the GET form, Inertia visit on submit
 * 3. NavSearch  - the top bar version, fed from the current page
 * 4. useSlashToFocus() - "/" anywhere focuses the field
 * ---------------------------------------------------------
 *
 * Dependencies: lib/browse-url, lucide-react
 * Used by: pages/home.tsx, layouts/public-layout.tsx
 */

import { router, usePage } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent, RefObject } from 'react';
import { buildHref, stateOf } from '@/lib/browse-url';
import { cn } from '@/lib/utils';
import type { ActiveFilters } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Sizes
// ──────────────────────────────────────────────
// The nav size has no Search button: Enter submits, and the page keeps
// its one filled primary button (DESIGN.md).
const SIZES = {
    nav: { box: 'h-10', input: 'text-label', button: '' },
    normal: { box: 'h-12', input: 'text-body', button: 'h-10 px-5' },
    hero: { box: 'h-17', input: 'text-body-l', button: 'h-14 px-7' },
} as const;

const NO_FILTERS: ActiveFilters = {
    type: [],
    industry: [],
    style: [],
    color: [],
};

// ──────────────────────────────────────────────
// 2. SiteSearch
// ──────────────────────────────────────────────
// A real GET form to /sites, so it works before JavaScript loads. With
// JavaScript the submit becomes an Inertia visit built by buildHref, so
// picked filters stay and the URL stays clean. Laravel comparison: a
// search form that GETs the index route, read back as request('q').
export default function SiteSearch({
    filters = NO_FILTERS,
    search = null,
    size = 'normal',
    id = `site-search-${size}`,
    slashToFocus = size !== 'normal',
    className,
}: {
    filters?: ActiveFilters;
    search?: string | null;
    size?: keyof typeof SIZES;
    // The top bar renders two copies (bar and phone row), so each needs
    // its own id, and only one may answer the "/" key.
    id?: string;
    slashToFocus?: boolean;
    className?: string;
}) {
    const [value, setValue] = useState(search ?? '');
    const field = useRef<HTMLInputElement>(null);
    const styles = SIZES[size];

    useSlashToFocus(field, slashToFocus);

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            buildHref('sites', stateOf(filters, value.trim() || null)),
            {},
            { preserveState: true, preserveScroll: true },
        );
    };

    return (
        <form
            role="search"
            action="/sites"
            method="get"
            onSubmit={handleSubmit}
            className={cn(
                'flex w-full items-center gap-2 rounded-pill border border-line bg-surface pr-1.5 shadow-rest focus-within:ring-2 focus-within:ring-focus-ring',
                size === 'nav' ? 'pl-3.5 shadow-none' : 'pl-5',
                styles.box,
                className,
            )}
        >
            <Search
                aria-hidden="true"
                strokeWidth={1.75}
                className={cn(
                    'shrink-0 text-ink-muted',
                    size === 'nav' ? 'size-4' : 'size-5',
                )}
            />
            <label htmlFor={id} className="sr-only">
                Search sites
            </label>
            <input
                ref={field}
                id={id}
                name="q"
                type="search"
                value={value}
                onChange={(event) => setValue(event.target.value)}
                placeholder={
                    size === 'nav'
                        ? 'Search sites'
                        : 'Search sites, e.g. stripe or fintech'
                }
                maxLength={100}
                className={cn(
                    'h-full min-w-0 flex-1 bg-transparent text-ink placeholder:text-ink-subtle focus:outline-none',
                    styles.input,
                )}
            />
            {size !== 'normal' ? (
                <kbd
                    aria-hidden="true"
                    className="hidden rounded-xs bg-surface-muted px-2 py-0.5 text-caption text-ink-muted sm:inline"
                >
                    /
                </kbd>
            ) : null}
            {size === 'nav' ? null : (
                <button
                    type="submit"
                    className={cn(
                        'inline-flex shrink-0 items-center rounded-pill bg-brand text-label text-on-brand hover:bg-brand-hover active:scale-[0.97]',
                        styles.button,
                    )}
                >
                    Search
                </button>
            )}
        </form>
    );
}

// ──────────────────────────────────────────────
// 3. NavSearch
// ──────────────────────────────────────────────
// On /sites the bar shows the current search and keeps the picked
// filters. Anywhere else it starts empty. The key resets the field when
// the search changes, for example after "Clear all".
type SearchPageProps = {
    filters?: { active?: ActiveFilters };
    search?: string | null;
};

export function NavSearch({
    placement,
    className,
}: {
    placement: 'bar' | 'row';
    className?: string;
}) {
    const { url, props } = usePage<SearchPageProps>();
    const onSites = /^\/sites(\?|$)/.test(url);
    const search = onSites ? (props.search ?? null) : null;

    return (
        <SiteSearch
            key={search ?? ''}
            size="nav"
            id={`site-search-${placement}`}
            slashToFocus={placement === 'bar'}
            search={search}
            filters={
                onSites ? (props.filters?.active ?? NO_FILTERS) : NO_FILTERS
            }
            className={className}
        />
    );
}

// ──────────────────────────────────────────────
// 4. useSlashToFocus()
// ──────────────────────────────────────────────
// Like GitHub: "/" jumps to search. Ignored while typing in another
// field, so a "/" in a form still types a slash.
export function useSlashToFocus(
    field: RefObject<HTMLInputElement | null>,
    enabled: boolean,
): void {
    useEffect(() => {
        if (!enabled) {
            return;
        }

        const onKey = (event: KeyboardEvent) => {
            const target = event.target as HTMLElement | null;
            const typing =
                target?.isContentEditable ||
                ['INPUT', 'TEXTAREA', 'SELECT'].includes(target?.tagName ?? '');

            if (
                event.key === '/' &&
                !typing &&
                !event.metaKey &&
                !event.ctrlKey
            ) {
                event.preventDefault();
                field.current?.focus();
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [field, enabled]);
}
