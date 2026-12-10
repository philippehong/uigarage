/**
 * Home
 *
 * The public home page: a centered headline, the newest published pages
 * as cards, and a way into the browse list (spec 002, FR-001).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types - page props
 * 2. Home  - hero, newest pages, empty state
 * ---------------------------------------------------------
 *
 * Dependencies: components/public/page-card, components/public/seo
 * Data source: App\Http\Controllers\PublicSite\HomeController
 */

import { Link } from '@inertiajs/react';
import PageCard, { PageCardGrid } from '@/components/public/page-card';
import Seo from '@/components/public/seo';
import type { PageCard as PageCardData, Seo as SeoData } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
type Props = {
    pages: PageCardData[];
    total: number;
    seo: SeoData;
};

// ──────────────────────────────────────────────
// 2. Home
// ──────────────────────────────────────────────
// One filled primary action (Browse all pages), per DESIGN.md.
export default function Home({ pages, total, seo }: Props) {
    return (
        <>
            <Seo seo={seo} />
            <div className="grid grid-cols-[minmax(0,1fr)] gap-12">
                <section className="mx-auto grid max-w-3xl justify-items-center gap-5 pt-8 text-center">
                    <h1 className="text-display-l">
                        Real website pages, split into sections
                    </h1>
                    <p className="max-w-prose text-body-l text-ink-muted">
                        Open any page to see every section outlined. Copy a
                        section to your AI tool as an image with its details.
                    </p>
                    <Link
                        href="/pages"
                        className="inline-flex h-12 items-center rounded-pill bg-brand px-6 text-label text-on-brand hover:bg-brand-hover"
                    >
                        Browse all pages
                    </Link>
                </section>

                <section aria-labelledby="newest" className="grid gap-6">
                    <div className="flex items-baseline justify-between gap-4">
                        <h2 id="newest" className="text-h2">
                            Newest pages
                        </h2>
                        {total > pages.length ? (
                            <Link
                                href="/pages"
                                className="rounded-pill text-label text-ink-muted underline-offset-4 hover:text-ink hover:underline"
                            >
                                See all {total.toLocaleString('en-US')}
                            </Link>
                        ) : null}
                    </div>
                    {pages.length > 0 ? (
                        <PageCardGrid>
                            {pages.map((page, index) => (
                                <PageCard
                                    key={page.id}
                                    page={page}
                                    priority={index === 0}
                                />
                            ))}
                        </PageCardGrid>
                    ) : (
                        <p className="rounded-lg border border-line bg-surface p-8 text-body">
                            No pages yet. New ones are added after review.
                        </p>
                    )}
                </section>
            </div>
        </>
    );
}
