/**
 * FontShow tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures - a font, one site, seo
 * 2. FontShow - name, count, source link, pages link, live samples, sites
 * ---------------------------------------------------------
 */

import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import FontShow from '@/pages/fonts/show';
import type { FontPageData } from '@/pages/fonts/show';
import type { BrowseSites, Seo } from '@/types/public';

vi.mock('@/components/public/seo', () => ({ default: () => null }));
// Head renders its children in place, so a test can find the font
// stylesheet. Link stays real.
vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    Head: ({ children }: { children: React.ReactNode }) => <>{children}</>,
}));

// ──────────────────────────────────────────────
// 1. Fixtures
// ──────────────────────────────────────────────
const seo: Seo = {
    title: 'Websites using Inter',
    description: '1 real website uses the Inter font.',
    canonical: 'https://uigarage.test/fonts/inter',
    noindex: true,
    image: null,
    breadcrumbs: [
        { label: 'Home', href: '/' },
        { label: 'Fonts', href: null },
        { label: 'Inter', href: null },
    ],
};

const font: FontPageData = {
    name: 'Inter',
    slug: 'inter',
    source: 'Google Fonts',
    sourceKey: 'google',
    sourceUrl: 'https://fonts.google.com/specimen/Inter',
    specimen: {
        website: 'Linear',
        weights: [400, 600],
        roles: [
            {
                role: 'h1',
                size: 56,
                weight: 600,
                line_height: 1.1,
                letter_spacing: -0.02,
                case: null,
                sample: 'Plan and build products',
            },
        ],
    },
    pagesHref: '/pages?font=inter',
};

const sites: BrowseSites = {
    items: [
        {
            id: 1,
            name: 'Linear',
            domain: 'linear.app',
            url: '/sites/linear',
            icon: null,
            industry: 'Project management',
            pageCount: 4,
            image: null,
            alt: 'Linear home page',
        },
    ],
    total: 1,
    currentPage: 1,
    lastPage: 1,
    prevUrl: null,
    nextUrl: null,
};

// ──────────────────────────────────────────────
// 2. FontShow
// ──────────────────────────────────────────────
describe('FontShow', () => {
    it('shows the font, its source, a specimen and the sites using it', () => {
        render(<FontShow font={font} sites={sites} seo={seo} />);

        expect(
            screen.getByRole('heading', { level: 1, name: 'Inter' }),
        ).toBeTruthy();
        expect(
            screen.getByText(/1 website in the library uses this font/),
        ).toBeTruthy();
        expect(
            screen
                .getByRole('link', { name: /Get the font/ })
                .getAttribute('href'),
        ).toBe('https://fonts.google.com/specimen/Inter');
        expect(
            screen
                .getByRole('link', { name: 'See pages using Inter' })
                .getAttribute('href'),
        ).toBe('/pages?font=inter');
        // Live text, not an image crop.
        expect(screen.getByText('Plan and build products')).toBeTruthy();
        expect(screen.getByText('Heading 1 · 56px · 600')).toBeTruthy();
        expect(
            document.querySelector(
                'link[href="https://fonts.bunny.net/css?family=inter:400,600&display=swap"]',
            ),
        ).toBeTruthy();
        expect(screen.queryByText(/close system font/)).toBeNull();
        expect(screen.getByText('Linear')).toBeTruthy();
    });

    it('leaves out the source link and specimen when there are none', () => {
        render(
            <FontShow
                font={{ ...font, sourceUrl: null, specimen: null }}
                sites={sites}
                seo={seo}
            />,
        );

        expect(screen.queryByRole('link', { name: /Get the font/ })).toBeNull();
        expect(screen.queryByText('Inter on Linear')).toBeNull();
    });

    it('notes the fallback for a self-hosted font', () => {
        render(
            <FontShow
                font={{ ...font, sourceKey: 'self_hosted' }}
                sites={sites}
                seo={seo}
            />,
        );

        expect(screen.getByText(/close system font/)).toBeTruthy();
        expect(document.querySelector('link[rel="stylesheet"]')).toBeNull();
    });
});
