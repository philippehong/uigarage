/**
 * PageCard
 *
 * One page card: the top of the page in a fixed 4:3 well,
 * the website and the page type. The whole card is one link to the page
 * view (spec 002, US1). On a website's own page every card is the same
 * site, so the "path" variant shows the URL path ("/pricing") instead.
 * After a word search the card quotes the section that matched, and its
 * link opens the page on that section.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. PageCard      - the card
 *    MatchQuote    - the words a search found, under the card
 * 2. PageCardGrid  - the responsive grid around cards
 * 3. SkeletonGrid  - loading state in the real layout
 * ---------------------------------------------------------
 *
 * Dependencies: Inertia Link, components/public/site-icon
 * Data source: App\Http\Presenters\PageCardPresenter
 */

import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import SiteIcon from '@/components/public/site-icon';
import type { PageCard as PageCardData } from '@/types/public';

// ──────────────────────────────────────────────
// 1. PageCard
// ──────────────────────────────────────────────
// `priority` is for the first card only: it loads eagerly with high
// fetch priority, every other card is lazy (DESIGN.md section 9).
export default function PageCard({
    page,
    priority = false,
    variant = 'site',
}: {
    page: PageCardData;
    priority?: boolean;
    variant?: 'site' | 'path';
}) {
    const subtitle = page.industry
        ? `${page.type?.name ?? 'Page'} in ${page.industry}`
        : (page.type?.name ?? 'Page');

    return (
        <Link
            href={page.url}
            className="group block rounded-lg border border-line bg-surface p-3 shadow-rest transition-transform duration-150 ease-out hover:-translate-y-0.5 hover:shadow-hover"
        >
            <figure className="m-0">
                <div className="aspect-[4/3] overflow-hidden rounded-md bg-surface-sunken">
                    {page.image ? (
                        <img
                            src={page.image.src}
                            width={page.image.width}
                            height={page.image.height}
                            alt={page.alt}
                            loading={priority ? 'eager' : 'lazy'}
                            fetchPriority={priority ? 'high' : 'auto'}
                            decoding="async"
                            className="size-full object-cover object-top"
                        />
                    ) : (
                        <span className="flex size-full items-center justify-center text-small text-ink-subtle">
                            Preview coming soon
                        </span>
                    )}
                </div>
                {variant === 'path' ? (
                    <figcaption className="grid gap-0.5 px-1 pt-3">
                        <span className="block truncate text-label text-ink">
                            {page.path}
                        </span>
                        <span className="block truncate text-small text-ink-muted">
                            {page.type?.name ?? 'Page'}
                        </span>
                    </figcaption>
                ) : (
                    <figcaption className="flex items-center gap-3 px-1 pt-3">
                        <SiteIcon
                            name={page.website.name}
                            icon={page.website.icon}
                        />
                        <span className="min-w-0">
                            <span className="block truncate text-label text-ink">
                                {page.website.name}
                            </span>
                            <span className="block truncate text-small text-ink-muted">
                                {subtitle}
                            </span>
                        </span>
                    </figcaption>
                )}
                {page.match ? (
                    <MatchQuote snippet={page.match.snippet} />
                ) : null}
            </figure>
        </Link>
    );
}

// The words a search matched, two lines at most. Plain text: React
// escapes it, so nothing from a captured site can become markup.
export function MatchQuote({ snippet }: { snippet: string }) {
    return (
        <p className="line-clamp-2 px-1 pt-2 text-small text-ink-muted">
            <span className="sr-only">Says: </span>
            {snippet}
        </p>
    );
}

// ──────────────────────────────────────────────
// 2. PageCardGrid
// ──────────────────────────────────────────────
// 1 column under 640, 2 under 1024, 3 above (DESIGN.md). Three wide
// columns keep each screenshot big enough to read.
export function PageCardGrid({ children }: { children: ReactNode }) {
    return (
        <div className="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
            {children}
        </div>
    );
}

// ──────────────────────────────────────────────
// 3. SkeletonGrid
// ──────────────────────────────────────────────
// 9 fills three full rows of three.
export function SkeletonGrid({ count = 9 }: { count?: number }) {
    return (
        <PageCardGrid>
            {Array.from({ length: count }, (_, index) => (
                <div
                    key={index}
                    aria-hidden="true"
                    className="rounded-lg border border-line bg-surface p-3"
                >
                    <div className="aspect-[4/3] animate-pulse rounded-md bg-surface-sunken" />
                    <div className="flex items-center gap-3 px-1 pt-3">
                        <span className="size-8 rounded-pill bg-surface-sunken" />
                        <span className="h-4 w-1/2 rounded-pill bg-surface-sunken" />
                    </div>
                </div>
            ))}
        </PageCardGrid>
    );
}
