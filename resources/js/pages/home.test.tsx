/**
 * Home page tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures - seo and one site card
 * 2. Home     - search trigger, newest sites, total link, empty state
 * ---------------------------------------------------------
 */

import {
    fireEvent,
    render as baseRender,
    screen,
} from '@testing-library/react';
import type { ReactElement } from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import GlobalSearchProvider from '@/components/public/global-search/search-provider';
import HeroOrbits from '@/components/public/hero-orbits';
import Home from '@/pages/home';
import type { Seo, SiteCard } from '@/types/public';

vi.mock('@/components/public/seo', () => ({ default: () => null }));
vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    usePage: () => ({ url: '/', props: {} }),
    router: { visit: vi.fn(), on: () => () => undefined },
}));

// The hero trigger opens the dialog owned by the public layout's
// provider, so the page renders inside it, as in the app.
function render(ui: ReactElement) {
    return baseRender(<GlobalSearchProvider>{ui}</GlobalSearchProvider>);
}

beforeEach(() => {
    vi.stubGlobal(
        'fetch',
        vi.fn(async () => ({
            ok: true,
            json: async () => ({
                groups: [],
                browse: null,
                total: 0,
                items: [],
            }),
        })),
    );
});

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

const hero = {
    tagline: 'Homepage headline',
    description: 'Homepage description',
    banner_badge: 'New',
    banner_copy: 'Collection update',
    banner_path: '/pages',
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
    it('uses public collection media for each orbit preview', () => {
        const artwork = {
            ...site,
            icon: '/icon.png',
            image: { src: '/home.webp', width: 480, height: 300 },
        };
        const { container, rerender } = baseRender(
            <HeroOrbits sites={[artwork]} variant="logos" />,
        );
        const sources = () =>
            [...container.querySelectorAll('img')].map((image) =>
                image.getAttribute('src'),
            );
        expect(new Set(sources())).toEqual(new Set(['/icon.png']));
        rerender(<HeroOrbits sites={[artwork]} variant="screenshots" />);
        expect(new Set(sources())).toEqual(new Set(['/home.webp']));
        expect(sources()).toHaveLength(1);
        const covers = Array.from({ length: 5 }, (_, i) => ({
            ...artwork,
            image: { ...artwork.image, src: '/cover-' + i + '.webp' },
        }));
        rerender(
            <HeroOrbits sites={[...covers, ...covers]} variant="screenshots" />,
        );
        expect(sources()).toHaveLength(5);
        expect(new Set(sources()).size).toBe(5);
        expect(
            [...container.querySelectorAll('.hero-orbit')].map(
                (ring) => ring.children.length,
            ),
        ).toEqual([3, 2]);
        rerender(<HeroOrbits sites={[site]} variant="screenshots" />);
        expect(sources()).toHaveLength(0);
    });

    it('shows screenshot orbits on the default homepage', () => {
        const artwork = {
            ...site,
            image: { src: '/home.webp', width: 480, height: 300 },
        };
        const { container } = render(
            <Home
                hero={hero}
                sites={[artwork]}
                total={1}
                pageTotal={1}
                seo={seo}
            />,
        );
        expect(
            container
                .querySelector('.hero-orbits')
                ?.getAttribute('data-variant'),
        ).toBe('screenshots');
    });

    it('lists the newest sites', () => {
        render(
            <Home
                hero={hero}
                sites={[site]}
                total={1}
                pageTotal={2}
                seo={seo}
            />,
        );

        expect(
            screen
                .getByRole('link', { name: /Collection update/ })
                .getAttribute('href'),
        ).toBe('/pages');
        expect(
            screen.getByRole('heading', { name: hero.tagline }),
        ).toBeTruthy();
        expect(screen.getByText(hero.description)).toBeTruthy();
        expect(
            screen.getByRole('heading', { name: 'Newest sites' }),
        ).toBeTruthy();
        expect(screen.getByText('GitHub')).toBeTruthy();
        // Everything is on screen, so no "browse all" count link.
        expect(screen.queryByText(/See all/)).toBeNull();
    });

    it('links to the full list when there are more sites', () => {
        render(
            <Home
                hero={hero}
                sites={[site]}
                total={40}
                pageTotal={80}
                seo={seo}
            />,
        );

        expect(
            screen
                .getByRole('link', { name: 'See all 40 sites' })
                .getAttribute('href'),
        ).toBe('/sites');
    });

    it('leads with a search that opens the global search', () => {
        render(
            <Home
                hero={hero}
                sites={[site]}
                total={1}
                pageTotal={2}
                seo={seo}
            />,
        );

        expect(
            screen
                .getByRole('link', { name: 'browse all pages' })
                .getAttribute('href'),
        ).toBe('/pages');

        fireEvent.click(
            document.querySelector(
                '[data-search-trigger="hero"]',
            ) as HTMLElement,
        );

        expect(screen.getByRole('dialog')).toBeTruthy();
    });

    it('opens the search when "/" is pressed', () => {
        render(
            <Home
                hero={hero}
                sites={[site]}
                total={1}
                pageTotal={2}
                seo={seo}
            />,
        );

        fireEvent.keyDown(window, { key: '/' });

        expect(screen.getByRole('dialog')).toBeTruthy();
    });

    it('explains an empty library', () => {
        render(
            <Home hero={hero} sites={[]} total={0} pageTotal={0} seo={seo} />,
        );

        expect(
            screen.getByText('No sites yet. New ones are added after review.'),
        ).toBeTruthy();
    });
});
