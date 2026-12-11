/**
 * Website page
 *
 * One website at /sites/{website}: icon, name, a link to the live site,
 * industry, styles and its published pages as cards (spec 002, US1b).
 * Pages are grouped by category (Landing pages, Pricing, Blog...), with
 * pills to show one category at a time, like Mobbin. Cards show the URL
 * path, since every card on this page is the same site.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types          - page props
 * 2. WebsiteShow    - header, category pills, grouped cards
 * 3. CategoryPills  - "All" plus one pill per category, with counts
 * 4. CategoryGroup  - a heading and the cards of one category
 * ---------------------------------------------------------
 *
 * Dependencies: components/public/*
 * Data source: App\Http\Controllers\PublicSite\WebsiteController
 */

import { Link } from '@inertiajs/react';
import { ExternalLink, Palette } from 'lucide-react';
import { useState } from 'react';
import Crumbs from '@/components/public/crumbs';
import PageCard, { PageCardGrid } from '@/components/public/page-card';
import Seo from '@/components/public/seo';
import SiteIcon from '@/components/public/site-icon';
import { useFlag } from '@/lib/feature-flags';
import { cn } from '@/lib/utils';
import type {
    PageCard as PageCardData,
    PageCategory,
    Seo as SeoData,
} from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
type Props = {
    website: {
        name: string;
        domain: string;
        icon: string | null;
        description: string | null;
        industry: { name: string; href: string } | null;
        styles: { name: string; href: string }[];
    };
    pages: (PageCardData & { category: string })[];
    categories: PageCategory[];
    seo: SeoData;
    /** Set when the site has a built style guide (spec 006). */
    style_guide_href?: string | null;
};

// ──────────────────────────────────────────────
// 2. WebsiteShow
// ──────────────────────────────────────────────
export default function WebsiteShow({
    website,
    pages,
    categories,
    seo,
    style_guide_href,
}: Props) {
    const showStyleGuide = useFlag('style-guides') && Boolean(style_guide_href);
    // null means "All". Local state, not the URL: the page is short and
    // every card is already loaded, so switching is instant.
    const [picked, setPicked] = useState<string | null>(null);
    const shown = picked
        ? categories.filter((category) => category.slug === picked)
        : categories;
    const tags = [
        ...(website.industry ? [website.industry] : []),
        ...website.styles,
    ];

    return (
        <>
            <Seo seo={seo} />
            <div className="grid grid-cols-[minmax(0,1fr)] gap-8">
                <div className="grid gap-3">
                    <Crumbs items={seo.breadcrumbs} />
                    <div className="flex items-center gap-4">
                        <SiteIcon
                            name={website.name}
                            icon={website.icon}
                            size="lg"
                        />
                        <div className="grid min-w-0 gap-1">
                            <h1 className="text-h1">{website.name}</h1>
                            <a
                                href={`https://${website.domain}/`}
                                rel="nofollow noopener"
                                target="_blank"
                                className="inline-flex w-fit items-center gap-1.5 rounded-pill text-body text-ink-muted underline-offset-4 hover:text-ink hover:underline"
                            >
                                {website.domain}
                                <ExternalLink
                                    aria-hidden="true"
                                    className="size-4"
                                />
                                <span className="sr-only">
                                    (opens the live site in a new tab)
                                </span>
                            </a>
                        </div>
                    </div>
                    {website.description ? (
                        <p className="max-w-prose text-body-l text-ink-muted">
                            {website.description}
                        </p>
                    ) : null}
                    {showStyleGuide && style_guide_href ? (
                        <Link
                            href={style_guide_href}
                            className="inline-flex h-10 w-fit items-center gap-2 rounded-pill border border-line bg-surface px-4 text-label text-ink hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                        >
                            <Palette aria-hidden="true" className="size-4" />
                            Style guide
                        </Link>
                    ) : null}
                    {tags.length > 0 ? (
                        <ul className="flex flex-wrap gap-2" aria-label="Tags">
                            {tags.map((tag) => (
                                <li key={tag.name}>
                                    <Link
                                        href={tag.href}
                                        className="inline-flex h-8 items-center rounded-pill border border-line bg-surface px-3 text-caption text-ink hover:bg-surface-muted"
                                    >
                                        {tag.name}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    ) : null}
                </div>
                {categories.length > 1 ? (
                    <CategoryPills
                        categories={categories}
                        total={pages.length}
                        picked={picked}
                        onPick={setPicked}
                    />
                ) : null}
                {shown.map((category, index) => (
                    <CategoryGroup
                        key={category.slug}
                        category={category}
                        pages={pages.filter(
                            (page) => page.category === category.slug,
                        )}
                        priority={index === 0}
                    />
                ))}
            </div>
        </>
    );
}

// ──────────────────────────────────────────────
// 3. CategoryPills
// ──────────────────────────────────────────────
// Toggle buttons (aria-pressed), not links: they only change what this
// page shows. Picking the active pill again goes back to All.
function CategoryPills({
    categories,
    total,
    picked,
    onPick,
}: {
    categories: PageCategory[];
    total: number;
    picked: string | null;
    onPick: (slug: string | null) => void;
}) {
    const pills = [{ slug: null, name: 'All', count: total }, ...categories];

    return (
        <div
            role="group"
            aria-label="Page categories"
            className="flex gap-2 overflow-x-auto pb-1 whitespace-nowrap"
        >
            {pills.map((pill) => {
                const isActive = picked === pill.slug;

                return (
                    <button
                        key={pill.slug ?? 'all'}
                        type="button"
                        aria-pressed={isActive}
                        onClick={() =>
                            onPick(isActive || !pill.slug ? null : pill.slug)
                        }
                        className={cn(
                            'inline-flex h-10 shrink-0 items-center gap-2 rounded-pill border px-4 text-label transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none active:scale-[0.97]',
                            isActive
                                ? 'border-transparent bg-brand-soft text-on-brand-soft'
                                : 'border-line bg-surface text-ink hover:bg-surface-muted',
                        )}
                    >
                        {pill.name}
                        <span className="text-caption text-ink-subtle tabular-nums">
                            {pill.count}
                        </span>
                    </button>
                );
            })}
        </div>
    );
}

// ──────────────────────────────────────────────
// 4. CategoryGroup
// ──────────────────────────────────────────────
// Only the first card of the first group loads eagerly (DESIGN.md 9).
function CategoryGroup({
    category,
    pages,
    priority,
}: {
    category: PageCategory;
    pages: PageCardData[];
    priority: boolean;
}) {
    return (
        <section
            aria-labelledby={`category-${category.slug}`}
            className="grid gap-4"
        >
            <h2 id={`category-${category.slug}`} className="text-h3">
                {category.name}{' '}
                <span className="text-body text-ink-subtle tabular-nums">
                    {category.count}
                </span>
            </h2>
            <PageCardGrid>
                {pages.map((page, index) => (
                    <PageCard
                        key={page.id}
                        page={page}
                        variant="path"
                        priority={priority && index === 0}
                    />
                ))}
            </PageCardGrid>
        </section>
    );
}
