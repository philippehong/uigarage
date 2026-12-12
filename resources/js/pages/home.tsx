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

import { Link, usePage } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { useFlag } from '@/lib/feature-flags';
import HeroOrbits from '@/components/public/hero-orbits';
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
    hero: {
        tagline: string;
        description: string;
        banner_badge: string | null;
        banner_copy: string | null;
        banner_path: string | null;
    };
    heroScreenshots?: string[];
    total: number;
    pageTotal: number;
    seo: SeoData;
};

// ──────────────────────────────────────────────
// 2. Home
// ──────────────────────────────────────────────
// One filled primary action (the Search button), per DESIGN.md. Browse
// all pages is a quiet text link under the search bar.
export default function Home({
    sites,
    total,
    seo,
    hero,
    heroScreenshots,
}: Props) {
    const preview = new URL(usePage().url, 'http://localhost').searchParams.get(
        'hero',
    );
    const variant = preview === 'logos' ? 'logos' : 'screenshots';

    // Only offer the setup link when the destination is available to this visitor.
    const mcpEnabled = useFlag('mcp');
    const bannerPath =
        hero.banner_path === '/mcp-setup' && !mcpEnabled
            ? null
            : hero.banner_path;
    const bannerContent = (
        <>
            {hero.banner_badge && (
                <span className="shrink-0 rounded-pill bg-brand px-2 py-1 text-caption text-on-brand">
                    {hero.banner_badge}
                </span>
            )}
            <span className="min-w-0 wrap-anywhere">{hero.banner_copy}</span>
            {bannerPath && (
                <ArrowRight aria-hidden="true" className="size-4 shrink-0" />
            )}
        </>
    );
    const bannerStyle =
        'inline-flex max-w-full items-center gap-2 rounded-pill border border-line bg-surface py-1 pr-3 pl-2 text-small font-medium text-ink';

    return (
        <>
            <Seo seo={seo} />
            <div className="grid grid-cols-[minmax(0,1fr)] gap-12">
                <section className="home-hero relative isolate grid place-items-center overflow-hidden py-16 sm:py-24">
                    <HeroOrbits
                        sites={sites}
                        variant={variant}
                        screenshots={heroScreenshots}
                    />
                    <div className="home-hero-copy relative grid w-full max-w-2xl justify-items-center gap-5 bg-bg text-center">
                        {hero.banner_copy &&
                            (bannerPath ? (
                                <Link
                                    href={bannerPath}
                                    className={
                                        bannerStyle +
                                        ' min-h-11 hover:bg-surface-muted'
                                    }
                                >
                                    {bannerContent}
                                </Link>
                            ) : (
                                <span className={bannerStyle}>
                                    {bannerContent}
                                </span>
                            ))}
                        <h1 className="text-display-l wrap-anywhere">
                            {hero.tagline}
                        </h1>
                        <p className="max-w-prose text-body-l wrap-anywhere text-ink-muted">
                            {hero.description}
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
                    </div>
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
