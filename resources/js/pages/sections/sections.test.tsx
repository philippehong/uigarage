/**
 * Sections list tests (spec 011, US7, rebuilt 2026-12-12 to match the
 * Pages and Sites lists)
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures       - seo, filters, a section example
 * 2. SectionsIndex  - filter bar, device links, cards, preview, empty state
 * ---------------------------------------------------------
 */

import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import SectionsIndex from '@/pages/sections/index';
import type { SectionExample } from '@/pages/sections/index';
import type { BrowseFilters, Seo } from '@/types/public';

vi.mock('@/components/public/seo', () => ({ default: () => null }));

// ──────────────────────────────────────────────
// 1. Fixtures
// ──────────────────────────────────────────────
const seo: Seo = {
    title: 'Pricing table examples from real websites',
    description: '3 real Pricing table sections.',
    canonical: 'https://uigarage.test/sections/pricing-table',
    noindex: false,
    image: null,
    heading: 'Pricing table examples from real websites',
    lede: '3 real Pricing table sections.',
    breadcrumbs: [
        { label: 'Home', href: '/' },
        { label: 'Sections', href: '/sections' },
        { label: 'Pricing table', href: null },
    ],
};

const example: SectionExample = {
    id: 7,
    title: 'Plans',
    alt: 'Plans section from Stripe',
    href: '/sites/stripe/pricing#plans',
    page: 'Stripe pricing page',
    website: {
        name: 'Stripe',
        domain: 'stripe.com',
        url: '/sites/stripe',
        icon: null,
    },
    image: { src: '/plans.avif', width: 1440, height: 800 },
    copy: {
        uigarage: 'section',
        version: 1,
        website: {
            name: 'Stripe',
            domain: 'stripe.com',
            industry: null,
            styles: [],
        },
        page: {
            title: 'Pricing',
            type: 'Pricing',
            url: 'https://stripe.com/pricing',
        },
        section: {
            type: 'Pricing table',
            title: 'Plans',
            description: null,
            position: 2,
            layout_notes: null,
            palette: [],
            styles: [],
            keywords: [],
            structured_data: null,
        },
        source: 'https://uigarage.test/sites/stripe/pricing#plans',
        image: { device: 'desktop', width: 1440, height: 800 },
    },
    copy_image: '/downloads/sections/7/desktop/clean',
};

const page = {
    total: 1,
    currentPage: 1,
    lastPage: 1,
    prevUrl: null,
    nextUrl: null,
};

const filters: BrowseFilters = {
    active: {
        type: [],
        industry: [],
        style: [],
        color: [],
        font: [],
        site: [],
        section: [{ slug: 'pricing-table', name: 'Pricing table' }],
        keyword: [],
    },
    options: {
        industries: [],
        styles: [],
        colors: [],
        fonts: [],
        sections: [
            {
                slug: 'pricing-table',
                name: 'Pricing table',
                group: 'Commerce',
                count: 3,
            },
            { slug: 'hero', name: 'Hero', group: 'Intro', count: 5 },
        ],
    },
    types: [],
};

// ──────────────────────────────────────────────
// 2. SectionsIndex
// ──────────────────────────────────────────────
describe('SectionsIndex', () => {
    it('uses the shared filter bar and links devices on the type path', () => {
        render(
            <SectionsIndex
                sections={{ ...page, items: [example] }}
                filters={filters}
                seo={seo}
            />,
        );

        expect(
            screen.getByRole('heading', { level: 1, name: seo.heading }),
        ).toBeTruthy();
        expect(screen.getByRole('toolbar', { name: 'Filters' })).toBeTruthy();
        expect(screen.getByText('1 section')).toBeTruthy();
        expect(
            screen.getByRole('link', { name: 'Mobile' }).getAttribute('href'),
        ).toBe('/sections/pricing-table?device=mobile');
        expect(
            screen
                .getByRole('link', { name: 'Remove Pricing table' })
                .getAttribute('href'),
        ).toBe('/sections');
    });

    it('shows cards that link into their page with Copy prompt', () => {
        render(
            <SectionsIndex
                sections={{ ...page, items: [example] }}
                filters={filters}
                seo={seo}
            />,
        );

        expect(
            screen
                .getByRole('img', { name: 'Plans section from Stripe' })
                .closest('a')
                ?.getAttribute('href'),
        ).toBe('/sites/stripe/pricing#plans');
        expect(
            screen.getByRole('button', {
                name: 'Copy prompt for Plans section from Stripe',
            }),
        ).toBeTruthy();
    });

    it('shows the page screenshot from the section down when it has tiles', () => {
        render(
            <SectionsIndex
                sections={{
                    ...page,
                    items: [
                        {
                            ...example,
                            preview: {
                                width: 1440,
                                height: 900,
                                tiles: [
                                    {
                                        src: '/t0.avif',
                                        top: -2700,
                                        height: 3000,
                                    },
                                    { src: '/t1.avif', top: 300, height: 1000 },
                                ],
                            },
                        },
                    ],
                }}
                filters={filters}
                seo={seo}
            />,
        );

        const preview = screen.getByRole('img', {
            name: 'Plans section from Stripe',
        });
        const tiles = preview.querySelectorAll('img');

        expect(preview.closest('a')?.getAttribute('href')).toBe(
            '/sites/stripe/pricing#plans',
        );
        expect(tiles).toHaveLength(2);
        expect(tiles[0].style.top).toBe('-300%');
        expect(tiles[1].style.top).toBe('33.3333%');
    });

    it('offers to clear filters when nothing matches', () => {
        render(
            <SectionsIndex
                sections={{ ...page, total: 0, items: [] }}
                filters={filters}
                seo={seo}
                device="mobile"
            />,
        );

        expect(
            screen.getByText('No sections match these filters.'),
        ).toBeTruthy();
        expect(
            screen
                .getByRole('link', { name: 'Show all sections' })
                .getAttribute('href'),
        ).toBe('/sections?device=mobile');
    });
});
