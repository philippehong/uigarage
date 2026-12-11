/**
 * FontShow
 *
 * The public page of one font (spec 006, US5): its name set in the font
 * itself, its source with a link to get it, live text samples in the
 * styles a real site sets it in, and the websites that use it. Open
 * fonts (Google, Fontshare) load for the samples; others fall back to a
 * close system font with a note.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types     - props
 * 2. FontShow  - header, samples, the sites grid, pagination
 * 3. Specimen  - live text styles from a style guide, when there is one
 * ---------------------------------------------------------
 *
 * Dependencies: SiteCard, PageCardGrid, Pagination, Seo, Crumbs, lib/site-fonts
 * Data source: App\Http\Controllers\PublicSite\FontController
 */

import { Head, Link } from '@inertiajs/react';
import { ExternalLink, Info } from 'lucide-react';
import Crumbs from '@/components/public/crumbs';
import { PageCardGrid } from '@/components/public/page-card';
import Pagination from '@/components/public/pagination';
import Seo from '@/components/public/seo';
import SiteCard from '@/components/public/site-card';
import { roleLabel } from '@/components/public/style-guide/parts';
import { fontStack, fontStylesheet, isFallbackFont } from '@/lib/site-fonts';
import type { BrowseSites, Seo as SeoData } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
export type FontPageData = {
    name: string;
    slug: string;
    source: string;
    sourceKey: string;
    sourceUrl: string | null;
    specimen: FontSpecimen | null;
    pagesHref: string;
};

export type FontSpecimen = {
    website: string;
    weights: number[];
    roles: {
        role: string;
        size: number;
        weight: number;
        line_height: number | null;
        letter_spacing: number;
        case: 'uppercase' | null;
        sample: string;
    }[];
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
    // The same shape the style guide uses, so both load fonts alike.
    const guideFont = {
        name: font.name,
        slug: font.slug,
        source: font.sourceKey,
        source_url: font.sourceUrl,
        roles: [],
        weights: font.specimen?.weights ?? [],
    };
    const stylesheet = fontStylesheet(guideFont);

    return (
        <>
            <Seo seo={seo} />
            {stylesheet ? (
                <Head>
                    <link rel="stylesheet" href={stylesheet} />
                </Head>
            ) : null}
            <div className="grid grid-cols-[minmax(0,1fr)] gap-8">
                <div className="grid gap-3">
                    <Crumbs items={seo.breadcrumbs} />
                    <h1
                        className="text-h1"
                        style={{ fontFamily: fontStack(font.name) }}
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
                    <Specimen
                        name={font.name}
                        specimen={font.specimen}
                        fallback={isFallbackFont(guideFont)}
                    />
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
// Live text in the styles a real site sets the font in. Large sizes
// shrink on phones so a display line still fits.
function Specimen({
    name,
    specimen,
    fallback,
}: {
    name: string;
    specimen: FontSpecimen;
    fallback: boolean;
}) {
    return (
        <section
            aria-labelledby="font-samples"
            className="grid gap-4 rounded-lg border border-line bg-surface p-6"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 id="font-samples" className="text-label text-ink-muted">
                    {name} on {specimen.website}
                </h2>
                {fallback ? (
                    <p className="inline-flex items-center gap-2 rounded-pill bg-brand-soft px-3 py-1.5 text-small text-on-brand-soft">
                        <Info aria-hidden="true" className="size-4 shrink-0" />
                        Shown in a close system font.
                    </p>
                ) : null}
            </div>
            <ul className="grid gap-5">
                {specimen.roles.map((role) => (
                    <li
                        key={role.role}
                        className="grid gap-1 border-t border-line pt-5 first:border-t-0 first:pt-0"
                    >
                        <p
                            className="break-words text-ink"
                            style={{
                                fontFamily: fontStack(name),
                                fontSize: `min(${role.size}px, max(${Math.min(role.size, 16)}px, ${(role.size * 0.155).toFixed(2)}vw))`,
                                fontWeight: role.weight,
                                lineHeight: role.line_height ?? 'normal',
                                letterSpacing: `${role.letter_spacing}em`,
                                textTransform: role.case ?? undefined,
                            }}
                        >
                            {role.sample}
                        </p>
                        <p className="text-caption text-ink-subtle tabular-nums">
                            {roleLabel(role.role)} · {role.size}px ·{' '}
                            {role.weight}
                        </p>
                    </li>
                ))}
            </ul>
        </section>
    );
}
