/**
 * Website page tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures    - a site with landing and blog pages
 * 2. WebsiteShow - paths on cards, grouped headings, category pills
 * ---------------------------------------------------------
 */

import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import WebsiteShow from '@/pages/sites/show';
import type { PageCard, Seo } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Fixtures
// ──────────────────────────────────────────────
vi.mock('@/components/public/seo', () => ({ default: () => null }));

// Release flags read Inertia's shared props, which a unit test has none
// of. `flags.styleGuides` turns the style-guides flag on per test.
const flags = vi.hoisted(() => ({ styleGuides: false }));
vi.mock('@/lib/feature-flags', () => ({
    useFlag: () => flags.styleGuides,
}));

const seo: Seo = {
    title: 'GitHub website pages',
    description: 'Pages of GitHub',
    canonical: 'https://uigarage.test/sites/github',
    noindex: false,
    image: null,
    breadcrumbs: [{ label: 'Home', href: '/' }],
};

function page(
    id: number,
    path: string,
    category: string,
): PageCard & {
    category: string;
} {
    return {
        id,
        url: `/sites/github/${id}`,
        path,
        title: path,
        type: { name: category === 'blog' ? 'Blog index' : 'Home', slug: 'x' },
        website: {
            name: 'GitHub',
            domain: 'github.com',
            url: '/sites/github',
            icon: null,
        },
        industry: null,
        image: null,
        alt: `GitHub ${path}`,
        category,
    };
}

const props = {
    website: {
        name: 'GitHub',
        domain: 'github.com',
        icon: null,
        description: null,
        industry: null,
        styles: [],
    },
    pages: [
        page(1, '/', 'landing'),
        page(2, '/features', 'landing'),
        page(3, '/blog', 'blog'),
    ],
    categories: [
        { slug: 'landing', name: 'Landing pages', count: 2 },
        { slug: 'blog', name: 'Blog', count: 1 },
    ],
    seo,
};

// ──────────────────────────────────────────────
// 2. WebsiteShow
// ──────────────────────────────────────────────
describe('WebsiteShow', () => {
    it('links the style guide only with the flag on and a guide built', () => {
        const { rerender } = render(
            <WebsiteShow
                {...props}
                style_guide_href="/sites/github/style-guide"
            />,
        );
        expect(screen.queryByRole('link', { name: 'Style guide' })).toBeNull();

        flags.styleGuides = true;
        rerender(
            <WebsiteShow
                {...props}
                style_guide_href="/sites/github/style-guide"
            />,
        );
        expect(
            screen
                .getByRole('link', { name: 'Style guide' })
                .getAttribute('href'),
        ).toBe('/sites/github/style-guide');

        rerender(<WebsiteShow {...props} style_guide_href={null} />);
        expect(screen.queryByRole('link', { name: 'Style guide' })).toBeNull();
        flags.styleGuides = false;
    });

    it('shows the URL path on each card and groups pages by category', () => {
        render(<WebsiteShow {...props} />);

        expect(screen.getByText('/features')).toBeTruthy();
        expect(
            screen.getByRole('heading', { level: 2, name: /Landing pages/ }),
        ).toBeTruthy();
        expect(
            screen.getByRole('heading', { level: 2, name: /Blog/ }),
        ).toBeTruthy();
    });

    it('shows one category when its pill is picked, and all again on a second click', () => {
        render(<WebsiteShow {...props} />);
        const blogPill = screen.getByRole('button', { name: /Blog/ });

        fireEvent.click(blogPill);

        expect(blogPill.getAttribute('aria-pressed')).toBe('true');
        expect(screen.queryByText('/features')).toBeNull();
        expect(screen.getByText('/blog')).toBeTruthy();

        fireEvent.click(blogPill);

        expect(screen.getByText('/features')).toBeTruthy();
    });

    it('hides the pills when the site has one category', () => {
        render(
            <WebsiteShow
                {...props}
                pages={[page(1, '/', 'landing')]}
                categories={[
                    { slug: 'landing', name: 'Landing pages', count: 1 },
                ]}
            />,
        );

        expect(screen.queryByRole('button', { name: /All/ })).toBeNull();
    });
});
