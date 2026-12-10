/**
 * Pages browse list
 *
 * The public list at /pages and /pages/{type}: title, filter bar, result
 * count, the page card grid and Previous / Next links. Handles loading
 * (skeletons), empty and full states (spec 002, US1).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types       - page props
 * 2. PagesIndex  - the page
 * 3. Results     - loading, empty or full grid
 * 4. Pagination  - Previous and Next links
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
import Seo from '@/components/public/seo';
import { useNavigating } from '@/hooks/use-navigating';
import { clearHref } from '@/lib/browse-url';
import type {
    BrowseFilters,
    BrowsePages,
    Seo as SeoData,
} from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
type Props = {
    pages: BrowsePages;
    filters: BrowseFilters;
    seo: SeoData;
};

// ──────────────────────────────────────────────
// 2. PagesIndex
// ──────────────────────────────────────────────
export default function PagesIndex({ pages, filters, seo }: Props) {
    const type = filters.active.type;
    const heading = type ? `${type.name} pages` : 'Pages';
    const lede = type
        ? `Real ${type.name.toLowerCase()} pages, captured from live websites with every section outlined.`
        : 'Real website pages, captured from live sites with every section outlined and tagged.';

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
                <FilterBar filters={filters} total={pages.total} />
                <ErrorBoundary message="The results did not load. Try again.">
                    <Results pages={pages} filters={filters} />
                </ErrorBoundary>
                <Pagination pages={pages} />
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
}: {
    pages: BrowsePages;
    filters: BrowseFilters;
}) {
    const navigating = useNavigating();
    const hasFilters = Object.values(filters.active).some(Boolean);

    if (navigating) {
        return <SkeletonGrid count={Math.min(8, pages.items.length || 8)} />;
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
                        href={clearHref()}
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
                <PageCard key={page.id} page={page} priority={index === 0} />
            ))}
        </PageCardGrid>
    );
}

// ──────────────────────────────────────────────
// 4. Pagination
// ──────────────────────────────────────────────
function Pagination({ pages }: { pages: BrowsePages }) {
    if (pages.lastPage <= 1) {
        return null;
    }

    const linkClass =
        'inline-flex h-10 items-center rounded-pill border border-line bg-surface px-4 text-label hover:bg-surface-muted';

    return (
        <nav
            aria-label="Pagination"
            className="flex items-center justify-between gap-4"
        >
            {pages.prevUrl ? (
                <Link href={pages.prevUrl} className={linkClass} rel="prev">
                    Previous
                </Link>
            ) : (
                <span />
            )}
            <span className="text-small text-ink-muted tabular-nums">
                Page {pages.currentPage} of {pages.lastPage}
            </span>
            {pages.nextUrl ? (
                <Link href={pages.nextUrl} className={linkClass} rel="next">
                    Next
                </Link>
            ) : (
                <span />
            )}
        </nav>
    );
}
