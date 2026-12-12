/**
 * FontIndex tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures  - two categories, one group per category
 * 2. FontIndex - title, category pills with the active one, font chips,
 *                empty state
 * ---------------------------------------------------------
 */

import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import FontIndex from '@/pages/fonts/index';
import type { FontCategoryLink, FontGroup } from '@/pages/fonts/index';
import type { Seo } from '@/types/public';

vi.mock('@/components/public/seo', () => ({ default: () => null }));

// ──────────────────────────────────────────────
// 1. Fixtures
// ──────────────────────────────────────────────
const seo: Seo = {
    title: 'Serif fonts used on real websites',
    description: '2 serif fonts.',
    canonical: 'https://uigarage.test/fonts/category/serif',
    noindex: true,
    image: null,
    breadcrumbs: [
        { label: 'Home', href: '/' },
        { label: 'Fonts', href: '/fonts' },
        { label: 'Serif', href: null },
    ],
};

const categories: FontCategoryLink[] = [
    {
        slug: 'sans-serif',
        label: 'Sans serif',
        count: 4,
        href: '/fonts/category/sans-serif',
    },
    { slug: 'serif', label: 'Serif', count: 2, href: '/fonts/category/serif' },
];

const groups: FontGroup[] = [
    {
        slug: 'Didone',
        label: 'Didone',
        href: null,
        fonts: [
            {
                name: 'Playfair Display',
                slug: 'playfair-display',
                href: '/fonts/playfair-display',
                sites: 3,
                subcategory: 'Didone',
                sourceKey: 'google',
            },
        ],
    },
    {
        slug: '',
        label: 'More Serif',
        href: null,
        fonts: [
            {
                name: 'Tiempos',
                slug: 'tiempos',
                href: '/fonts/tiempos',
                sites: 1,
                subcategory: null,
                sourceKey: 'self_hosted',
            },
        ],
    },
];

// ──────────────────────────────────────────────
// 2. FontIndex
// ──────────────────────────────────────────────
describe('FontIndex', () => {
    it('shows the category, its pills and its fonts', () => {
        render(
            <FontIndex
                categories={categories}
                activeCategory="serif"
                groups={groups}
                total={2}
                seo={seo}
            />,
        );
        const link = (name: string | RegExp) =>
            screen.getByRole('link', { name });

        expect(
            screen.getByRole('heading', { level: 1, name: 'Serif fonts' }),
        ).toBeTruthy();
        expect(link(/^Serif/).getAttribute('aria-current')).toBe('page');
        expect(link(/^All/).getAttribute('aria-current')).toBeNull();
        expect(screen.getByRole('heading', { name: 'Didone' })).toBeTruthy();
        expect(link(/Playfair Display/).getAttribute('href')).toBe(
            '/fonts/playfair-display',
        );
        expect(screen.getByText(', 3 sites')).toBeTruthy();
        expect(link(/Tiempos/).getAttribute('href')).toBe('/fonts/tiempos');
    });

    it('says so when there are no fonts yet', () => {
        render(
            <FontIndex
                categories={[]}
                activeCategory={null}
                groups={[]}
                total={0}
                seo={seo}
            />,
        );

        expect(screen.getByText(/No fonts yet/)).toBeTruthy();
    });
});
