/**
 * Sites browse list
 *
 * The public list at /sites (spec 004): the same filter bar
 * as /pages, a grid of site cards and Previous / Next links. Handles
 * loading (skeletons), empty and full states.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types       - page props
 * 2. SitesIndex  - the page
 * 3. Results     - loading, empty or full grid
 * ---------------------------------------------------------
 *
 * Dependencies: components/public/*, hooks/use-navigating, lib/browse-url
 * Data source: App\Http\Controllers\PublicSite\SiteBrowseController
 */

import { Link } from '@inertiajs/react';
import ErrorBoundary from '@/components/error-boundary';
import Crumbs from '@/components/public/crumbs';
import FilterBar from '@/components/public/filter-bar';
import { PageCardGrid, SkeletonGrid } from '@/components/public/page-card';
import Pagination from '@/components/public/pagination';
import Seo from '@/components/public/seo';
import SiteCard from '@/components/public/site-card';
import { useNavigating } from '@/hooks/use-navigating';
import SiteSearch from '@/components/public/site-search';
import { clearHref } from '@/lib/browse-url';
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
                {/* The top bar now opens the global search, so the site
                    name search lives on this list (spec 005). */}
                <SiteSearch
                    key={search ?? ''}
                    id="site-search-list"
                    search={search}
                    filters={filters.active}
                    className="max-w-xl"
                />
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
// 3. Results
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
        Object.values(filters.active).some(
            (values) => (values ?? []).length > 0,
        );

    if (navigating) {
        return <SkeletonGrid count={Math.min(9, sites.items.length || 9)} />;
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
