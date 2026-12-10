/**
 * Seo
 *
 * Head tags for public pages: title, description, canonical, robots and
 * the social image. Rendered on the server through Inertia SSR.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Seo - the Head block
 * ---------------------------------------------------------
 *
 * Data source: the `seo` prop built by the public controllers
 */

import { Head } from '@inertiajs/react';
import type { Seo as SeoProps } from '@/types/public';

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
            <meta
                head-key="robots"
                name="robots"
                content={seo.noindex ? 'noindex, follow' : 'index, follow'}
            />
            <meta head-key="og:title" property="og:title" content={seo.title} />
            <meta
                head-key="og:description"
                property="og:description"
                content={seo.description}
            />
            {seo.image ? (
                <meta
                    head-key="og:image"
                    property="og:image"
                    content={seo.image}
                />
            ) : null}
        </Head>
    );
}
