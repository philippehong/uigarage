/**
 * Home page tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures - seo and one site card
 * 2. Home     - newest sites, total link, empty state
 * ---------------------------------------------------------
 */

import { render, screen } from '@testing-library/react';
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
    pages: 2,
    image: null,
};

// ──────────────────────────────────────────────
// 2. Home
// ──────────────────────────────────────────────
describe('Home', () => {
    it('lists the newest sites', () => {
        render(<Home sites={[site]} total={1} seo={seo} />);

        expect(
            screen.getByRole('heading', { name: 'Newest sites' }),
        ).toBeTruthy();
        expect(screen.getByText('GitHub')).toBeTruthy();
        // Everything is on screen, so no "browse all" count link.
        expect(screen.queryByText(/sites, browse all pages/)).toBeNull();
    });

    it('links to the full list when there are more sites', () => {
        render(<Home sites={[site]} total={40} seo={seo} />);

        expect(screen.getByText('40 sites, browse all pages')).toBeTruthy();
    });

    it('explains an empty library', () => {
        render(<Home sites={[]} total={0} seo={seo} />);

        expect(
            screen.getByText('No sites yet. New ones are added after review.'),
        ).toBeTruthy();
    });
});
