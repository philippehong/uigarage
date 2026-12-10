/**
 * Website page
 *
 * One website at /sites/{website}: name, domain, industry, styles and its
 * published pages as cards (spec 002, US1b).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types       - page props
 * 2. WebsiteShow - header and page cards
 * ---------------------------------------------------------
 *
 * Dependencies: components/public/*
 * Data source: App\Http\Controllers\PublicSite\WebsiteController
 */

import { Link } from '@inertiajs/react';
import Crumbs from '@/components/public/crumbs';
import PageCard, { PageCardGrid } from '@/components/public/page-card';
import Seo from '@/components/public/seo';
import type { PageCard as PageCardData, Seo as SeoData } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
type Props = {
    website: {
        name: string;
        domain: string;
        description: string | null;
        industry: { name: string; href: string } | null;
        styles: { name: string; href: string }[];
    };
    pages: PageCardData[];
    seo: SeoData;
};

// ──────────────────────────────────────────────
// 2. WebsiteShow
// ──────────────────────────────────────────────
export default function WebsiteShow({ website, pages, seo }: Props) {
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
                    <h1 className="text-h1">{website.name}</h1>
                    <p className="text-body text-ink-muted">{website.domain}</p>
                    {website.description ? (
                        <p className="max-w-prose text-body-l text-ink-muted">
                            {website.description}
                        </p>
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
                <PageCardGrid>
                    {pages.map((page, index) => (
                        <PageCard
                            key={page.id}
                            page={page}
                            priority={index === 0}
                        />
                    ))}
                </PageCardGrid>
            </div>
        </>
    );
}
