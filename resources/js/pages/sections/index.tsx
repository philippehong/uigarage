/**
 * Sections hub
 *
 * The public gallery at /sections and /sections/{type}: title, filter
 * bar, result count, the card grid and Previous / Next pages. Handles
 * loading (skeletons), empty and full states.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types         - page props
 * 2. SectionsHub   - the page
 * 3. Results       - loading, empty or full grid
 * 4. Pagination    - Previous and Next links
 * ---------------------------------------------------------
 *
 * Dependencies: components/public/*, hooks/use-navigating
 * Data source: App\Http\Controllers\PublicSite\SectionHubController
 */

import { Link } from '@inertiajs/react';
import ErrorBoundary from '@/components/error-boundary';
import Crumbs from '@/components/public/crumbs';
import FilterBar from '@/components/public/filter-bar';
import SectionCard, {
    SectionCardGrid,
    SkeletonGrid,
} from '@/components/public/section-card';
import Seo from '@/components/public/seo';
import { useNavigating } from '@/hooks/use-navigating';
import { clearHref } from '@/lib/hub-url';
import type {
    HubFilters,
    HubSections,
    Seo as SeoData,
    TypeOption,
} from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
type Props = {
    type: { name: string; slug: string } | null;
    sections: HubSections;
    filters: HubFilters;
    types: TypeOption[];
    seo: SeoData;
};

// ──────────────────────────────────────────────
// 2. SectionsHub
// ──────────────────────────────────────────────
export default function SectionsHub({
    type,
    sections,
    filters,
    types,
    seo,
}: Props) {
    const heading = type ? `${type.name} sections` : 'Sections';
    const lede = type
        ? `${type.name} sections from real websites, split out and tagged.`
        : 'Sections from real websites, split out and tagged.';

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
                    types={types}
                    currentType={type?.slug ?? null}
                    total={sections.total}
                />
                <ErrorBoundary message="The results did not load. Try again.">
                    <Results sections={sections} filters={filters} />
                </ErrorBoundary>
                <Pagination sections={sections} />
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
    sections,
    filters,
}: {
    sections: HubSections;
    filters: HubFilters;
}) {
    const navigating = useNavigating();
    const hasFilters = Object.values(filters.active).some(Boolean);

    if (navigating) {
        return <SkeletonGrid count={Math.min(8, sections.items.length || 8)} />;
    }

    if (sections.items.length === 0) {
        return (
            <div className="grid justify-items-start gap-4 rounded-lg border border-line bg-surface p-8">
                <p className="text-body">
                    {hasFilters
                        ? 'No sections match these filters.'
                        : 'No sections here yet. New ones are added after review.'}
                </p>
                {hasFilters ? (
                    <Link
                        href={clearHref(filters.baseUrl)}
                        className="inline-flex h-10 items-center rounded-pill bg-brand px-4 text-label text-on-brand hover:bg-brand-hover"
                    >
                        Clear filters
                    </Link>
                ) : null}
            </div>
        );
    }

    return (
        <SectionCardGrid>
            {sections.items.map((section, index) => (
                <SectionCard
                    key={section.id}
                    section={section}
                    priority={index === 0}
                />
            ))}
        </SectionCardGrid>
    );
}

// ──────────────────────────────────────────────
// 4. Pagination
// ──────────────────────────────────────────────
function Pagination({ sections }: { sections: HubSections }) {
    if (sections.lastPage <= 1) {
        return null;
    }

    const linkClass =
        'inline-flex h-10 items-center rounded-pill border border-line bg-surface px-4 text-label hover:bg-surface-muted';

    return (
        <nav
            aria-label="Pages"
            className="flex items-center justify-between gap-4"
        >
            {sections.prevUrl ? (
                <Link href={sections.prevUrl} className={linkClass} rel="prev">
                    Previous
                </Link>
            ) : (
                <span />
            )}
            <span className="text-small text-ink-muted tabular-nums">
                Page {sections.currentPage} of {sections.lastPage}
            </span>
            {sections.nextUrl ? (
                <Link href={sections.nextUrl} className={linkClass} rel="next">
                    Next
                </Link>
            ) : (
                <span />
            )}
        </nav>
    );
}
