/**
 * Sites browse list
 *
 * The public list at /sites (spec 004): a search box, the same filter bar
 * as /pages, a grid of site cards and Previous / Next links. Handles
 * loading (skeletons), empty and full states.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types       - page props
 * 2. SitesIndex  - the page
 * 3. SearchBox   - a GET form that keeps the filters
 * 4. Results     - loading, empty or full grid
 * ---------------------------------------------------------
 *
 * Dependencies: components/public/*, hooks/use-navigating, lib/browse-url
 * Data source: App\Http\Controllers\PublicSite\SiteBrowseController
 */

import { Link, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import ErrorBoundary from '@/components/error-boundary';
import Crumbs from '@/components/public/crumbs';
import FilterBar from '@/components/public/filter-bar';
import { PageCardGrid, SkeletonGrid } from '@/components/public/page-card';
import Pagination from '@/components/public/pagination';
import Seo from '@/components/public/seo';
import SiteCard from '@/components/public/site-card';
import { useNavigating } from '@/hooks/use-navigating';
import { buildHref, clearHref, stateOf } from '@/lib/browse-url';
import type {
    BrowseFilters,
    BrowseSites,
    Seo as SeoData,
} from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
type Props = {
    sites: BrowseSites;
    filters: BrowseFilters;
    search: string | null;
    seo: SeoData;
};

// ──────────────────────────────────────────────
// 2. SitesIndex
// ──────────────────────────────────────────────
export default function SitesIndex({ sites, filters, search, seo }: Props) {
    return (
        <>
            <Seo seo={seo} />
            <div className="grid grid-cols-[minmax(0,1fr)] gap-8">
                <div className="grid gap-3">
                    <Crumbs items={seo.breadcrumbs} />
                    <h1 className="text-h1">Sites</h1>
                    <p className="max-w-prose text-body-l text-ink-muted">
                        Real websites in the library. Search by name or
                        industry, or filter by style and color.
                    </p>
                </div>
                <SearchBox filters={filters} search={search} />
                <FilterBar
                    filters={filters}
                    total={sites.total}
                    target="sites"
                    search={search}
                />
                <ErrorBoundary message="The results did not load. Try again.">
                    <Results sites={sites} filters={filters} search={search} />
                </ErrorBoundary>
                <Pagination page={sites} />
            </div>
        </>
    );
}

// ──────────────────────────────────────────────
// 3. SearchBox
// ──────────────────────────────────────────────
// A real GET form to /sites, so it works without JavaScript. With
// JavaScript it becomes an Inertia visit built by buildHref, so the
// filters stay picked and the URL stays clean. Laravel comparison: like
// a search form posting back to the same index route with request()->q.
export function SearchBox({
    filters,
    search,
}: {
    filters: BrowseFilters;
    search: string | null;
}) {
    const [value, setValue] = useState(search ?? '');

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            buildHref('sites', stateOf(filters.active, value.trim() || null)),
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
            className="flex max-w-xl items-center gap-2"
        >
            <label htmlFor="site-search" className="sr-only">
                Search sites
            </label>
            <div className="relative flex-1">
                <Search
                    aria-hidden="true"
                    strokeWidth={1.75}
                    className="pointer-events-none absolute top-1/2 left-4 size-4 -translate-y-1/2 text-ink-muted"
                />
                <input
                    id="site-search"
                    name="q"
                    type="search"
                    value={value}
                    onChange={(event) => setValue(event.target.value)}
                    placeholder="Search sites, e.g. stripe or fintech"
                    maxLength={100}
                    className="h-12 w-full rounded-pill border border-line bg-surface pr-4 pl-11 text-body text-ink placeholder:text-ink-subtle focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                />
            </div>
            <button
                type="submit"
                className="inline-flex h-12 items-center rounded-pill bg-brand px-6 text-label text-on-brand hover:bg-brand-hover"
            >
                Search
            </button>
        </form>
    );
}

// ──────────────────────────────────────────────
// 4. Results
// ──────────────────────────────────────────────
// Empty has two cases: the search or filters left nothing (offer a way
// back), or nothing is published yet (say so plainly).
function Results({
    sites,
    filters,
    search,
}: {
    sites: BrowseSites;
    filters: BrowseFilters;
    search: string | null;
}) {
    const navigating = useNavigating();
    const narrowed =
        Boolean(search) ||
        Object.values(filters.active).some((values) => values.length > 0);

    if (navigating) {
        return <SkeletonGrid count={Math.min(8, sites.items.length || 8)} />;
    }

    if (sites.items.length === 0) {
        return (
            <div className="grid justify-items-start gap-4 rounded-lg border border-line bg-surface p-8">
                <p className="text-body">
                    {narrowed
                        ? 'No sites match this search and these filters.'
                        : 'No sites here yet. New ones are added after review.'}
                </p>
                {narrowed ? (
                    <Link
                        href={clearHref('sites')}
                        className="inline-flex h-10 items-center rounded-pill bg-brand px-4 text-label text-on-brand hover:bg-brand-hover"
                    >
                        Show all sites
                    </Link>
                ) : null}
            </div>
        );
    }

    return (
        <PageCardGrid>
            {sites.items.map((site, index) => (
                <SiteCard key={site.id} site={site} priority={index === 0} />
            ))}
        </PageCardGrid>
    );
}
