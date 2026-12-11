/**
 * Home
 *
 * The public home page: a centered headline, a big search trigger that
 * opens the global search dialog (spec 005), a quiet link into the page
 * list, and the newest published websites as cards (spec 004).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types - page props
 * 2. Home  - hero with search, newest sites, empty state
 * ---------------------------------------------------------
 *
 * Dependencies: components/public/site-card, page-card (grid), seo
 * Data source: App\Http\Controllers\PublicSite\HomeController
 */

import { Link } from '@inertiajs/react';
import { PageCardGrid } from '@/components/public/page-card';
import Seo from '@/components/public/seo';
import SiteCard from '@/components/public/site-card';
import { SearchTrigger } from '@/components/public/global-search/search-provider';
import type { Seo as SeoData, SiteCard as SiteCardData } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
type Props = {
    sites: SiteCardData[];
    total: number;
    pageTotal: number;
    seo: SeoData;
};

// ──────────────────────────────────────────────
// 2. Home
// ──────────────────────────────────────────────
// One filled primary action (the Search button), per DESIGN.md. Browse
// all pages is a quiet text link under the search bar.
export default function Home({ sites, total, seo }: Props) {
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
                    <SearchTrigger size="hero" className="mt-3 max-w-2xl" />
                    <p className="text-small text-ink-muted">
                        or{' '}
                        <Link
                            href="/pages"
                            className="rounded-pill text-ink underline underline-offset-4 hover:text-ink-muted"
                        >
                            browse all pages
                        </Link>
                    </p>
                </section>

                <section aria-labelledby="newest" className="grid gap-6">
                    <div className="flex items-baseline justify-between gap-4">
                        <h2 id="newest" className="text-h2">
                            Newest sites
                        </h2>
                        {total > sites.length ? (
                            <Link
                                href="/sites"
                                className="rounded-pill text-label text-ink-muted underline-offset-4 hover:text-ink hover:underline"
                            >
                                See all {total.toLocaleString('en-US')} sites
                            </Link>
                        ) : null}
                    </div>
                    {sites.length > 0 ? (
                        <PageCardGrid>
                            {sites.map((site, index) => (
                                <SiteCard
                                    key={site.id}
                                    site={site}
                                    priority={index === 0}
                                />
                            ))}
                        </PageCardGrid>
                    ) : (
                        <p className="rounded-lg border border-line bg-surface p-8 text-body">
                            No sites yet. New ones are added after review.
                        </p>
                    )}
                </section>
            </div>
        </>
    );
}
