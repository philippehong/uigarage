/**
 * PageCard
 *
 * One page card: the top of the page in a fixed 4:3 well,
 * the website and the page type. The whole card is one link to the page
 * view (spec 002, US1). On a website's own page every card is the same
 * site, so the "path" variant shows the URL path ("/pricing") instead.
 * With a section filter the card's link opens the page on the section
 * that matched. A word search also quotes that section, with the words
 * marked, and every filtered card says why it is there ("Says it in 3
 * sections", "In the page title only").
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. PageCard      - the card
 *    MatchQuote    - the words a search found, under the card
 *    markWords()   - the snippet split into plain and marked parts
 *    matchReason() - "Says it in 3 sections" and the like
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
    search = null,
}: {
    page: PageCardData;
    priority?: boolean;
    variant?: 'site' | 'path';
    // The word search, to mark its words in the quote.
    search?: string | null;
}) {
    const reason = page.match ? matchReason(page.match, Boolean(search)) : null;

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
                {page.match?.snippet ? (
                    <MatchQuote snippet={page.match.snippet} search={search} />
                ) : null}
                {reason ? (
                    <span className="block px-1 pt-1.5 text-caption text-ink-subtle">
                        {reason}
                    </span>
                ) : null}
            </figure>
        </Link>
    );
}

// The words a search matched, two lines at most. Plain text: React
// escapes every part, so nothing from a captured site can become markup.
// Only our own <mark> is added around the searched words.
export function MatchQuote({
    snippet,
    search = null,
}: {
    snippet: string;
    search?: string | null;
}) {
    return (
        <p className="line-clamp-2 px-1 pt-2 text-small text-ink-muted">
            <span className="sr-only">Says: </span>
            {markWords(snippet, search).map((part, index) =>
                part.marked ? (
                    <mark
                        key={index}
                        className="rounded-xs bg-brand-soft px-0.5 font-semibold text-on-brand-soft"
                    >
                        {part.text}
                    </mark>
                ) : (
                    part.text
                ),
            )}
        </p>
    );
}

// Splits the snippet around every searched word, case blind, the way the
// server matched it (a word may sit inside a longer one: "price" in
// "pricing"). Words are split like the server does: letters and digits.
export function markWords(
    snippet: string,
    search: string | null | undefined,
): { text: string; marked: boolean }[] {
    const words = (search ?? '')
        .toLowerCase()
        .split(/[^\p{L}\p{N}]+/u)
        .filter((word) => word.length > 0);

    if (words.length === 0) {
        return [{ text: snippet, marked: false }];
    }

    // Escaped, so a word can never act as a pattern. Longest first, so
    // "pricing" wins over "pric" when both were typed.
    const pattern = new RegExp(
        `(${words
            .sort((a, b) => b.length - a.length)
            .map((word) => word.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'))
            .join('|')})`,
        'giu',
    );

    return snippet
        .split(pattern)
        .filter((text) => text.length > 0)
        .map((text) => ({
            text,
            marked: words.includes(text.toLowerCase()),
        }));
}

// Why this card is in the list. A word search found it in some sections
// or only in its title; other section filters only ever match sections.
export function matchReason(
    match: NonNullable<PageCardData['match']>,
    isWordSearch: boolean,
): string | null {
    if (match.reason === 'title') {
        return 'In the page title only';
    }

    const sections =
        match.count === 1 ? '1 section' : `${match.count} sections`;

    return isWordSearch ? `Says it in ${sections}` : `Matches ${sections}`;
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
