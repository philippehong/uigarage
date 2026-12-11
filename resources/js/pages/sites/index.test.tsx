/**
 * Sites list tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures  - props, one site card, router mock
 * 2. SitesIndex - cards, count, empty states
 * 3. SearchBox  - submits a clean URL that keeps the filters
 * ---------------------------------------------------------
 */

import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import SitesIndex from '@/pages/sites/index';
import type { BrowseFilters, BrowseSites, Seo, SiteCard } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Fixtures
// ──────────────────────────────────────────────
const { visit } = vi.hoisted(() => ({ visit: vi.fn() }));

vi.mock('@/components/public/seo', () => ({ default: () => null }));
vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    router: { get: visit, on: () => () => undefined },
}));

beforeEach(() => visit.mockReset());

const seo: Seo = {
    title: 'Sites',
    description: 'Real websites',
    canonical: 'https://uigarage.test/sites',
    noindex: false,
    image: null,
    breadcrumbs: [{ label: 'Home', href: '/' }],
};

const site: SiteCard = {
    id: 6,
    name: 'GitHub',
    domain: 'github.com',
    url: '/sites/github',
    icon: null,
    industry: 'Developer tools',
    pageCount: 4,
    image: null,
    alt: 'GitHub website',
};

function props(
    items: SiteCard[],
    active: Partial<BrowseFilters['active']> = {},
    search: string | null = null,
) {
    const sites: BrowseSites = {
        items,
        total: items.length,
        currentPage: 1,
        lastPage: 1,
        prevUrl: null,
        nextUrl: null,
    };

    return {
        sites,
        filters: {
            active: { industry: [], style: [], color: [], type: [], ...active },
            options: { industries: [], styles: [], colors: [] },
            types: [],
        },
        search,
        seo,
    };
}

// ──────────────────────────────────────────────
// 2. SitesIndex
// ──────────────────────────────────────────────
describe('SitesIndex', () => {
    it('lists site cards with the site count', () => {
        render(<SitesIndex {...props([site])} />);

        expect(
            screen.getByRole('heading', { level: 1, name: 'Sites' }),
        ).toBeTruthy();
        expect(screen.getByText('GitHub')).toBeTruthy();
        expect(screen.getByText('1 site')).toBeTruthy();
    });

    it('offers a way back when the search finds nothing', () => {
        render(<SitesIndex {...props([], {}, 'zzz')} />);

        expect(
            screen.getByText('No sites match this search and these filters.'),
        ).toBeTruthy();
        expect(
            screen
                .getByRole('link', { name: 'Show all sites' })
                .getAttribute('href'),
        ).toBe('/sites');
    });

    it('says plainly when nothing is published yet', () => {
        render(<SitesIndex {...props([])} />);

        expect(
            screen.getByText(
                'No sites here yet. New ones are added after review.',
            ),
        ).toBeTruthy();
    });
});

// ──────────────────────────────────────────────
// 3. SearchBox
// ──────────────────────────────────────────────
describe('SearchBox', () => {
    it('searches while keeping the picked filters', () => {
        render(
            <SitesIndex
                {...props([site], {
                    industry: [{ slug: 'fintech', name: 'Fintech' }],
                })}
            />,
        );

        fireEvent.change(screen.getByLabelText('Search sites'), {
            target: { value: ' stripe ' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Search' }));

        expect(visit).toHaveBeenCalledWith(
            '/sites?industry=fintech&q=stripe',
            {},
            { preserveState: true, preserveScroll: true },
        );
    });
});
