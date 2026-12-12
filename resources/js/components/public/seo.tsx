/**
 * Seo
 *
 * Head tags for public pages: title, description, canonical, robots, the
 * social image and JSON-LD structured data (spec 011, US4). Rendered on
 * the server through Inertia SSR, so search engines and AI crawlers read
 * them without running JavaScript.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Seo          - the Head block
 * 2. structuredData() - WebPage + BreadcrumbList (+ ImageObjects) as JSON-LD
 * 3. jsonForScript()  - JSON safe to put inside a script tag
 * ---------------------------------------------------------
 *
 * Data source: the `seo` prop built by the public controllers
 */

import { Head } from '@inertiajs/react';
import type { Seo as SeoProps } from '@/types/public';

const SITE_NAME = 'UI Garage';

// ──────────────────────────────────────────────
// 1. Seo
// ──────────────────────────────────────────────
// Every tag has a head-key, so navigating between pages replaces the
// tags instead of stacking duplicates.
export default function Seo({ seo }: { seo: SeoProps }) {
    return (
        <Head title={seo.title}>
            <meta
                head-key="description"
                name="description"
                content={seo.description}
            />
            <link head-key="canonical" rel="canonical" href={seo.canonical} />
            {seo.markdown ? (
                <link
                    head-key="alternate-markdown"
                    rel="alternate"
                    type="text/markdown"
                    href={seo.markdown}
                />
            ) : null}
            <meta
                head-key="robots"
                name="robots"
                content={seo.noindex ? 'noindex, follow' : 'index, follow'}
            />
            <meta head-key="og:type" property="og:type" content="website" />
            <meta
                head-key="og:site_name"
                property="og:site_name"
                content={SITE_NAME}
            />
            <meta head-key="og:url" property="og:url" content={seo.canonical} />
            <meta head-key="og:title" property="og:title" content={seo.title} />
            <meta
                head-key="og:description"
                property="og:description"
                content={seo.description}
            />
            <meta
                head-key="twitter:card"
                name="twitter:card"
                content={seo.image ? 'summary_large_image' : 'summary'}
            />
            {seo.image ? (
                <meta
                    head-key="og:image"
                    property="og:image"
                    content={seo.image}
                />
            ) : null}
            <script
                head-key="ld-json"
                type="application/ld+json"
                dangerouslySetInnerHTML={{
                    __html: jsonForScript(structuredData(seo)),
                }}
            />
        </Head>
    );
}

// ──────────────────────────────────────────────
// 2. structuredData()
// ──────────────────────────────────────────────
// One graph per page: the page itself, where it sits (breadcrumbs) and,
// on a page view, its screenshots. The last crumb has no link (it is the
// current page), so it takes the canonical URL.
export function structuredData(seo: SeoProps): Record<string, unknown> {
    const page: Record<string, unknown> = {
        '@type':
            seo.images && seo.images.length > 0 ? 'WebPage' : 'CollectionPage',
        '@id': seo.canonical,
        url: seo.canonical,
        name: seo.title,
        description: seo.description,
        isPartOf: { '@type': 'WebSite', name: SITE_NAME },
    };

    if (seo.image) {
        page.primaryImageOfPage = { '@type': 'ImageObject', url: seo.image };
    }
    if (seo.images && seo.images.length > 0) {
        page.image = seo.images.map((image) => ({
            '@type': 'ImageObject',
            contentUrl: image.url,
            caption: image.caption,
        }));
    }

    const graph: Record<string, unknown>[] = [page];

    if (seo.breadcrumbs.length > 1) {
        graph.push({
            '@type': 'BreadcrumbList',
            itemListElement: seo.breadcrumbs.map((crumb, index) => ({
                '@type': 'ListItem',
                position: index + 1,
                name: crumb.label,
                item: crumb.href ?? seo.canonical,
            })),
        });
    }

    return { '@context': 'https://schema.org', '@graph': graph };
}

// ──────────────────────────────────────────────
// 3. jsonForScript()
// ──────────────────────────────────────────────
// "</script>" inside a page title would end the tag early, so every "<"
// is escaped. JSON parsers read < as "<".
export function jsonForScript(data: unknown): string {
    return JSON.stringify(data).replace(/</g, '\\u003c');
}
