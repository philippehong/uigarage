/**
 * Section type pages tests (spec 011, US7)
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures        - seo, a type summary, a section example
 * 2. SectionsIndex   - groups, counts, links
 * 3. SectionTypeShow - device switch, cards, Copy prompt
 * ---------------------------------------------------------
 */

import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import SectionsIndex from '@/pages/sections/index';
import SectionTypeShow from '@/pages/sections/show';
import type { SectionExample } from '@/pages/sections/show';
import type { Seo } from '@/types/public';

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

// ──────────────────────────────────────────────
// 2. SectionsIndex
// ──────────────────────────────────────────────
describe('SectionsIndex', () => {
    it('lists each group with its types and counts', () => {
        render(
            <SectionsIndex
                seo={{ ...seo, breadcrumbs: [{ label: 'Home', href: '/' }] }}
                groups={[
                    {
                        name: 'Commerce',
                        types: [
                            {
                                name: 'Pricing table',
                                slug: 'pricing-table',
                                href: '/sections/pricing-table',
                                count: 3,
                                image: null,
                            },
                        ],
                    },
                ]}
            />,
        );

        expect(screen.getByRole('heading', { name: 'Commerce' })).toBeTruthy();
        expect(
            screen
                .getByRole('link', { name: /Pricing table\s*3 examples/ })
                .getAttribute('href'),
        ).toBe('/sections/pricing-table');
    });
});

// ──────────────────────────────────────────────
// 3. SectionTypeShow
// ──────────────────────────────────────────────
describe('SectionTypeShow', () => {
    it('shows the device switch and a card that links into its page', () => {
        render(
            <SectionTypeShow
                type={{ name: 'Pricing table', slug: 'pricing-table' }}
                device="desktop"
                devices={['desktop', 'tablet', 'mobile']}
                sections={{ ...page, items: [example] }}
                seo={seo}
            />,
        );

        expect(
            screen.getByRole('heading', { level: 1, name: seo.heading }),
        ).toBeTruthy();
        expect(
            screen
                .getByRole('link', { name: 'Desktop' })
                .getAttribute('aria-current'),
        ).toBe('page');
        expect(
            screen.getByRole('link', { name: 'Mobile' }).getAttribute('href'),
        ).toBe('/sections/pricing-table?device=mobile');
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

    it('says so when a device has no captures', () => {
        render(
            <SectionTypeShow
                type={{ name: 'Pricing table', slug: 'pricing-table' }}
                device="mobile"
                devices={['desktop', 'tablet', 'mobile']}
                sections={{ ...page, total: 0, items: [] }}
                seo={seo}
            />,
        );

        expect(
            screen.getByText(/No mobile captures of this section yet/),
        ).toBeTruthy();
    });
});
