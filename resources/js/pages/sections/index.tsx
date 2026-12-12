/**
 * Sections browse list
 *
 * /sections and /sections/{type} (spec 011, US7, rebuilt 2026-12-12 to
 * match Pages and Sites): title, the shared filter bar (device switch,
 * word search, section type, page type, industry, style, color, font),
 * result count, a grid of section cards and Previous / Next links.
 * Handles loading (skeletons), empty and full states like /pages.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types         - page props, one section card
 * 2. SectionsIndex - the page
 * 3. Results       - loading, empty or full grid
 * 4. SectionGrid   - wide crops in 3 columns, phone crops in 4
 * 5. SectionCard   - preview, site, page, Copy prompt
 * 6. SectionPreview - the page screenshot from the section's top down
 * ---------------------------------------------------------
 *
 * Dependencies: components/public/*, hooks/use-navigating
 * Data source: App\Http\Controllers\PublicSite\SectionTypeController
 */

import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import ErrorBoundary from '@/components/error-boundary';
import CopyPromptButton from '@/components/public/copy-prompt-button';
import Crumbs from '@/components/public/crumbs';
import FilterBar from '@/components/public/filter-bar';
import Pagination from '@/components/public/pagination';
import Seo from '@/components/public/seo';
import SiteIcon from '@/components/public/site-icon';
import { useNavigating } from '@/hooks/use-navigating';
import { clearHref } from '@/lib/browse-url';
import { cn } from '@/lib/utils';
import type {
    BrowseFilters,
    CopyPayload,
    Device,
    Paginated,
    PublicImage,
    Seo as SeoData,
    WebsiteRef,
} from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
export type SectionExample = {
    id: number;
    title: string;
    alt: string;
    href: string;
    page: string;
    website: WebsiteRef;
    image: PublicImage | null;
    // A window onto the full page, starting at the section (page units).
    preview?: SectionWindow | null;
    copy: CopyPayload;
    copy_image: string;
};

export type SectionWindow = {
    width: number;
    height: number;
    tiles: { src: string; top: number; height: number }[];
};

type Props = {
    sections: Paginated<SectionExample>;
    filters: BrowseFilters;
    seo: SeoData;
    // The words a section must say, from the "Says" pill.
    search?: string | null;
    // No device in the URL means desktop crops.
    device?: Device | null;
};

// ──────────────────────────────────────────────
// 2. SectionsIndex
// ──────────────────────────────────────────────
export default function SectionsIndex({
    sections,
    filters,
    seo,
    search = null,
    device = null,
}: Props) {
    // One section type is a landing page ("Hero examples"); several are
    // a filtered view of all sections.
    const picked = filters.active.section ?? [];
    const type = picked.length === 1 ? picked[0] : null;
    const heading = search
        ? `Sections that say "${search}"`
        : (seo.heading ?? (type ? `${type.name} examples` : 'Sections'));
    const lede =
        seo.lede ??
        (type
            ? `Real ${type.name.toLowerCase()} sections from live websites.`
            : 'Real website sections from live sites, sorted by type. Copy any one as a prompt for your AI tool.');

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
                    total={sections.total}
                    target="sections"
                    search={search}
                    device={device}
                />
                <ErrorBoundary message="The results did not load. Try again.">
                    <Results
                        sections={sections}
                        filters={filters}
                        search={search}
                        device={device}
                    />
                </ErrorBoundary>
                <Pagination page={sections} />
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
    search,
    device,
}: {
    sections: Paginated<SectionExample>;
    filters: BrowseFilters;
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
        return <SkeletonGrid device={device} />;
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
                        href={clearHref('sections', null, device)}
                        className="inline-flex h-10 items-center rounded-pill bg-brand px-4 text-label text-on-brand hover:bg-brand-hover"
                    >
                        Show all sections
                    </Link>
                ) : null}
            </div>
        );
    }

    return (
        <SectionGrid device={device}>
            {sections.items.map((section, index) => (
                <SectionCard
                    key={section.id}
                    section={section}
                    device={device}
                    priority={index === 0}
                />
            ))}
        </SectionGrid>
    );
}

// ──────────────────────────────────────────────
// 4. SectionGrid
// ──────────────────────────────────────────────
// Same columns as the Pages grid (1, 2, then 3). Phone crops are narrow
// and tall, so they get more columns.
function SectionGrid({
    device,
    children,
}: {
    device: Device | null;
    children: ReactNode;
}) {
    return (
        <div
            className={cn(
                'grid gap-6',
                device === 'mobile'
                    ? 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-4'
                    : 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3',
            )}
        >
            {children}
        </div>
    );
}

function SkeletonGrid({ device }: { device: Device | null }) {
    return (
        <SectionGrid device={device}>
            {Array.from({ length: 9 }, (_, index) => (
                <div
                    key={index}
                    aria-hidden="true"
                    className="rounded-lg border border-line bg-surface p-3"
                >
                    <div
                        className={cn(
                            'animate-pulse rounded-md bg-surface-sunken',
                            device === 'mobile'
                                ? 'aspect-[3/4]'
                                : 'aspect-[16/10]',
                        )}
                    />
                    <div className="flex items-center gap-3 px-1 pt-3">
                        <span className="size-8 rounded-pill bg-surface-sunken" />
                        <span className="h-4 w-1/2 rounded-pill bg-surface-sunken" />
                    </div>
                </div>
            ))}
        </SectionGrid>
    );
}

// ──────────────────────────────────────────────
// 5. SectionCard
// ──────────────────────────────────────────────
// The preview links to the section inside its page. Every preview sits
// in the same frame, so the grid reads in even rows like the Pages grid.
// Copy prompt sits outside the link, so a click copies without leaving.
function SectionCard({
    section,
    device,
    priority,
}: {
    section: SectionExample;
    device: Device | null;
    priority: boolean;
}) {
    const frame = device === 'mobile' ? 'aspect-[3/4]' : 'aspect-[16/10]';

    return (
        <article className="grid content-start gap-3 rounded-lg border border-line bg-surface p-3 shadow-rest">
            <Link
                href={section.href}
                className={cn(
                    'relative block overflow-hidden rounded-md bg-surface-sunken focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none',
                    frame,
                )}
            >
                {section.preview && section.preview.tiles.length > 0 ? (
                    <SectionPreview
                        preview={section.preview}
                        alt={section.alt}
                        priority={priority}
                    />
                ) : section.image ? (
                    <img
                        src={section.image.src}
                        width={section.image.width}
                        height={section.image.height}
                        alt={section.alt}
                        loading={priority ? 'eager' : 'lazy'}
                        fetchPriority={priority ? 'high' : 'auto'}
                        decoding="async"
                        className="block size-full object-cover object-top"
                    />
                ) : (
                    <span className="flex size-full items-center justify-center text-small text-ink-subtle">
                        Preview coming soon
                    </span>
                )}
            </Link>
            <div className="flex items-center gap-3 px-1">
                <SiteIcon
                    name={section.website.name}
                    icon={section.website.icon}
                />
                <Link href={section.href} className="min-w-0 flex-1">
                    <span className="block truncate text-label text-ink">
                        {section.website.name}
                    </span>
                    <span className="block truncate text-small text-ink-muted">
                        {section.page}
                    </span>
                </Link>
                <CopyPromptButton
                    imageUrl={section.copy_image}
                    screenshotUrl={section.image?.src ?? null}
                    payload={section.copy}
                    label={section.alt}
                    compact
                />
            </div>
        </article>
    );
}

// ──────────────────────────────────────────────
// 6. SectionPreview
// ──────────────────────────────────────────────
// The full page screenshot, shown from the section's top down to the
// bottom of the frame (Philippe, 2026-12-12). A thin navbar then comes
// with what sits under it, instead of being stretched to fill the card.
// Tiles are placed in percentages of the window, so it needs no
// measuring at any card width.
function SectionPreview({
    preview,
    alt,
    priority,
}: {
    preview: SectionWindow;
    alt: string;
    priority: boolean;
}) {
    const percent = (value: number) =>
        `${((value / Math.max(1, preview.height)) * 100).toFixed(4)}%`;

    return (
        <span role="img" aria-label={alt} className="absolute inset-0">
            {preview.tiles.map((tile) => (
                <img
                    key={tile.src}
                    src={tile.src}
                    alt=""
                    width={preview.width}
                    height={tile.height}
                    loading={priority ? 'eager' : 'lazy'}
                    fetchPriority={priority ? 'high' : 'auto'}
                    decoding="async"
                    className="absolute left-0 block w-full max-w-none"
                    style={{
                        top: percent(tile.top),
                        height: percent(tile.height),
                    }}
                />
            ))}
        </span>
    );
}
