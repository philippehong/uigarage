/**
 * Pages browse list
 *
 * The public list at /pages and /pages/{type}: title, filter bar, result
 * count, the page card grid and Previous / Next links. Handles loading
 * (skeletons), empty and full states (spec 002, US1).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types       - page props (search and device come from spec 005)
 * 2. PagesIndex  - the page
 * 3. Results     - loading, empty or full grid
 * ---------------------------------------------------------
 *
 * Dependencies: components/public/*, hooks/use-navigating
 * Data source: App\Http\Controllers\PublicSite\PageBrowseController
 */

import { Link } from '@inertiajs/react';
import ErrorBoundary from '@/components/error-boundary';
import Crumbs from '@/components/public/crumbs';
import FilterBar from '@/components/public/filter-bar';
import PageCard, {
    PageCardGrid,
    SkeletonGrid,
} from '@/components/public/page-card';
import Pagination from '@/components/public/pagination';
import Seo from '@/components/public/seo';
import { useNavigating } from '@/hooks/use-navigating';
import { clearHref } from '@/lib/browse-url';
import type {
    BrowseFilters,
    BrowsePages,
    BrowseSort,
    Device,
    Seo as SeoData,
} from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
type Props = {
    pages: BrowsePages;
    filters: BrowseFilters;
    seo: SeoData;
    // Set by the global search dialog (spec 005).
    search?: string | null;
    device?: Device | null;
    // Newest (default) or A to Z.
    sort?: BrowseSort | null;
};

// ──────────────────────────────────────────────
// 2. PagesIndex
// ──────────────────────────────────────────────
export default function PagesIndex({
    pages,
    filters,
    seo,
    search = null,
    device = null,
    sort = 'newest',
}: Props) {
    // One page type is a landing page ("Pricing pages"); several are a
    // filtered view of all pages.
    const type =
        filters.active.type.length === 1 ? filters.active.type[0] : null;
    // A word search names itself in the heading, so the page says what
    // it is showing before the person reads the bar.
    const heading = search
        ? `Pages that say "${search}"`
        : (seo.heading ?? (type ? `${type.name} pages` : 'Pages'));
    const lede =
        seo.lede ??
        (type
            ? `Real ${type.name.toLowerCase()} pages, captured from live websites with every section outlined.`
            : 'Real website pages, captured from live sites with every section outlined and tagged.');

    return (
        <>
            <Seo seo={seo} />
            <div className="grid grid-cols-[minmax(0,1fr)] gap-8">
                <div className="grid gap-3">
                    <Crumbs items={seo.breadcrumbs} />
                    <h1 className="text-h1">{heading}</h1>
                    <p className="max-w-prose text-body-l text-ink-muted">
                        {lede}
                    </p>
                </div>
                <FilterBar
                    filters={filters}
                    total={pages.total}
                    search={search}
                    device={device}
                    sort={sort}
                />
                <ErrorBoundary message="The results did not load. Try again.">
                    <Results
                        pages={pages}
                        filters={filters}
                        search={search}
                        device={device}
                    />
                </ErrorBoundary>
                <Pagination page={pages} />
            </div>
        </>
    );
}

// ──────────────────────────────────────────────
// 3. Results
// ──────────────────────────────────────────────
// Empty has two cases: filters left nothing (offer Clear filters), or
// nothing is published yet (say so plainly).
function Results({
    pages,
    filters,
    search,
    device,
}: {
    pages: BrowsePages;
    filters: BrowseFilters;
    // The word search, which narrows the list too and is marked in quotes.
    search: string | null;
    device: Device | null;
}) {
    const navigating = useNavigating();
    const hasFilters =
        Boolean(search) ||
        Object.values(filters.active).some(
            (values) => (values ?? []).length > 0,
        );

    if (navigating) {
        return <SkeletonGrid count={Math.min(9, pages.items.length || 9)} />;
    }

    if (pages.items.length === 0) {
        return (
            <div className="grid justify-items-start gap-4 rounded-lg border border-line bg-surface p-8">
                <p className="text-body">
                    {hasFilters
                        ? 'No pages match these filters.'
                        : 'No pages here yet. New ones are added after review.'}
                </p>
                {hasFilters ? (
                    <Link
                        href={clearHref('pages', null, device)}
                        className="inline-flex h-10 items-center rounded-pill bg-brand px-4 text-label text-on-brand hover:bg-brand-hover"
                    >
                        Clear filters
                    </Link>
                ) : null}
            </div>
        );
    }

    return (
        <PageCardGrid>
            {pages.items.map((page, index) => (
                <PageCard
                    key={page.id}
                    page={page}
                    priority={index === 0}
                    search={search}
                />
            ))}
        </PageCardGrid>
    );
}
