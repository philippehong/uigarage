/**
 * Seo tests
 *
 * The JSON-LD graph built for every public page (spec 011, US4).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures
 * 2. structuredData() - list pages, page views, breadcrumbs
 * 3. jsonForScript()  - no early "</script>"
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import { jsonForScript, structuredData } from '@/components/public/seo';
import type { Seo } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Fixtures
// ──────────────────────────────────────────────
const base: Seo = {
    title: 'Fintech website design examples',
    description: 'Real fintech websites.',
    canonical: 'https://uigarage.net/industries/fintech',
    noindex: false,
    image: null,
    breadcrumbs: [
        { label: 'Home', href: 'https://uigarage.net' },
        { label: 'Fintech', href: null },
    ],
};

// ──────────────────────────────────────────────
// 2. structuredData()
// ──────────────────────────────────────────────
describe('structuredData', () => {
    it('describes a list as a CollectionPage with breadcrumbs', () => {
        const graph = structuredData(base)['@graph'] as Record<
            string,
            unknown
        >[];

        expect(graph[0]['@type']).toBe('CollectionPage');
        expect(graph[0].url).toBe(base.canonical);
        expect(graph[1]['@type']).toBe('BreadcrumbList');
        const items = graph[1].itemListElement as { item: string }[];
        // The current page has no link, so it uses the canonical URL.
        expect(items[1].item).toBe(base.canonical);
    });

    it('describes a page view as a WebPage with captioned images', () => {
        const graph = structuredData({
            ...base,
            image: 'https://cdn.test/og.png',
            images: [
                {
                    url: 'https://cdn.test/hero.avif',
                    caption: 'Hero section from Stripe',
                },
            ],
        })['@graph'] as Record<string, unknown>[];

        expect(graph[0]['@type']).toBe('WebPage');
        expect(graph[0].primaryImageOfPage).toEqual({
            '@type': 'ImageObject',
            url: 'https://cdn.test/og.png',
        });
        expect(graph[0].image).toEqual([
            {
                '@type': 'ImageObject',
                contentUrl: 'https://cdn.test/hero.avif',
                caption: 'Hero section from Stripe',
            },
        ]);
    });

    it('leaves out breadcrumbs on a page with only one crumb', () => {
        const graph = structuredData({
            ...base,
            breadcrumbs: [{ label: 'Home', href: null }],
        })['@graph'] as unknown[];

        expect(graph).toHaveLength(1);
    });
});

// ──────────────────────────────────────────────
// 3. jsonForScript()
// ──────────────────────────────────────────────
describe('jsonForScript', () => {
    it('escapes "<" so a title cannot close the script tag', () => {
        const json = jsonForScript({ name: '</script><b>' });

        expect(json).not.toContain('</script>');
        expect(JSON.parse(json)).toEqual({ name: '</script><b>' });
    });
});
