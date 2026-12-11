/**
 * Home page tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures - seo and one site card
 * 2. Home     - search, newest sites, total link, empty state
 * ---------------------------------------------------------
 */

import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import Home from '@/pages/home';
import type { Seo, SiteCard } from '@/types/public';

vi.mock('@/components/public/seo', () => ({ default: () => null }));

// ──────────────────────────────────────────────
// 1. Fixtures
// ──────────────────────────────────────────────
const seo: Seo = {
    title: 'UI Garage',
    description: 'Real pages',
    canonical: 'https://uigarage.test',
    noindex: false,
    image: null,
    breadcrumbs: [],
};

const site: SiteCard = {
    id: 6,
    name: 'GitHub',
    domain: 'github.com',
    url: '/sites/github',
    icon: null,
    industry: null,
    pageCount: 2,
    image: null,
    alt: 'GitHub website',
};

// ──────────────────────────────────────────────
// 2. Home
// ──────────────────────────────────────────────
describe('Home', () => {
    it('lists the newest sites', () => {
        render(<Home sites={[site]} total={1} pageTotal={2} seo={seo} />);

        expect(
            screen.getByRole('heading', { name: 'Newest sites' }),
        ).toBeTruthy();
        expect(screen.getByText('GitHub')).toBeTruthy();
        // Everything is on screen, so no "browse all" count link.
        expect(screen.queryByText(/See all/)).toBeNull();
    });

    it('links to the full list when there are more sites', () => {
        render(<Home sites={[site]} total={40} pageTotal={80} seo={seo} />);

        expect(
            screen
                .getByRole('link', { name: 'See all 40 sites' })
                .getAttribute('href'),
        ).toBe('/sites');
    });

    it('leads with a site search that goes to /sites', () => {
        render(<Home sites={[site]} total={1} pageTotal={2} seo={seo} />);

        const form = screen.getByRole('search');
        expect(form.getAttribute('action')).toBe('/sites');
        expect(screen.getByLabelText('Search sites')).toBeTruthy();
        expect(
            screen
                .getByRole('link', { name: 'browse all pages' })
                .getAttribute('href'),
        ).toBe('/pages');
    });

    it('focuses the search when "/" is pressed', () => {
        render(<Home sites={[site]} total={1} pageTotal={2} seo={seo} />);

        fireEvent.keyDown(window, { key: '/' });

        expect(document.activeElement).toBe(
            screen.getByLabelText('Search sites'),
        );
    });

    it('explains an empty library', () => {
        render(<Home sites={[]} total={0} pageTotal={0} seo={seo} />);

        expect(
            screen.getByText('No sites yet. New ones are added after review.'),
        ).toBeTruthy();
    });
});
