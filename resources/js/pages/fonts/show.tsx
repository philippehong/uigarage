/**
 * FontShow
 *
 * The public page of one font (spec 006, US5): its name set in the font
 * itself when the visitor has it, its source with a link to get it, a
 * specimen cut from a real site, and the websites that use it.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types     - props
 * 2. FontShow  - header, specimen, the sites grid, pagination
 * 3. Specimen  - the image cut from a style guide, when there is one
 * ---------------------------------------------------------
 *
 * Dependencies: SiteCard, PageCardGrid, Pagination, Seo, Crumbs
 * Data source: App\Http\Controllers\PublicSite\FontController
 */

import { Link } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';
import Crumbs from '@/components/public/crumbs';
import { PageCardGrid } from '@/components/public/page-card';
import Pagination from '@/components/public/pagination';
import Seo from '@/components/public/seo';
import SiteCard from '@/components/public/site-card';
import type { BrowseSites, Seo as SeoData } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
export type FontPageData = {
    name: string;
    slug: string;
    source: string;
    sourceUrl: string | null;
    specimen: { src: string; website: string } | null;
    pagesHref: string;
};

type Props = {
    font: FontPageData;
    sites: BrowseSites;
    seo: SeoData;
};

// ──────────────────────────────────────────────
// 2. FontShow
// ──────────────────────────────────────────────
// The server answers 404 for a font no public site uses, so the list is
// never empty here.
export default function FontShow({ font, sites, seo }: Props) {
    return (
        <>
            <Seo seo={seo} />
            <div className="grid grid-cols-[minmax(0,1fr)] gap-8">
                <div className="grid gap-3">
                    <Crumbs items={seo.breadcrumbs} />
                    <h1
                        className="text-h1"
                        style={{
                            fontFamily: `"${font.name}", ui-sans-serif, system-ui, sans-serif`,
                        }}
                    >
                        {font.name}
                    </h1>
                    <p className="max-w-prose text-body-l text-ink-muted">
                        {sites.total === 1
                            ? '1 website in the library uses this font.'
                            : `${sites.total} websites in the library use this font.`}{' '}
                        Source: {font.source}.
                    </p>
                    <div className="flex flex-wrap items-center gap-3">
                        <Link
                            href={font.pagesHref}
                            className="inline-flex h-10 items-center rounded-pill bg-brand px-4 text-label text-on-brand hover:bg-brand-hover focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                        >
                            See pages using {font.name}
                        </Link>
                        {font.sourceUrl ? (
                            <a
                                href={font.sourceUrl}
                                rel="nofollow noopener"
                                target="_blank"
                                className="inline-flex items-center gap-1 rounded-pill text-label text-ink underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                            >
                                Get the font
                                <ExternalLink
                                    aria-hidden="true"
                                    className="size-4"
                                />
                                <span className="sr-only">
                                    (opens in a new tab)
                                </span>
                            </a>
                        ) : null}
                    </div>
                </div>
                {font.specimen ? (
                    <Specimen name={font.name} specimen={font.specimen} />
                ) : null}
                <section className="grid gap-4" aria-labelledby="font-sites">
                    <h2 id="font-sites" className="text-h2">
                        Websites using {font.name}
                    </h2>
                    <PageCardGrid>
                        {sites.items.map((site, index) => (
                            <SiteCard
                                key={site.id}
                                site={site}
                                priority={index === 0}
                            />
                        ))}
                    </PageCardGrid>
                    <Pagination page={sites} />
                </section>
            </div>
        </>
    );
}

// ──────────────────────────────────────────────
// 3. Specimen
// ──────────────────────────────────────────────
// A real headline in the font, so the page shows it even when the
// visitor does not have the font installed.
function Specimen({
    name,
    specimen,
}: {
    name: string;
    specimen: { src: string; website: string };
}) {
    return (
        <figure className="m-0 grid gap-2 rounded-lg border border-line bg-surface p-4">
            <img
                src={specimen.src}
                alt={`${name} as used on ${specimen.website}`}
                loading="lazy"
                decoding="async"
                className="max-h-48 w-auto rounded-md object-contain object-left"
            />
            <figcaption className="text-small text-ink-muted">
                {name} on {specimen.website}
            </figcaption>
        </figure>
    );
}
