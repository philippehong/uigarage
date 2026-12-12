/**
 * Pages browse list tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures      - a card and browse props
 * 2. Browse list   - cards with alt text, empty state, active pills
 * 3. groupOptions  - industries grouped under their parent
 * ---------------------------------------------------------
 */

import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { groupOptions, pillLabel } from '@/components/public/filter-bar';
import PagesIndex from '@/pages/pages/index';
import type {
    BrowseFilters,
    FilterOption,
    PageCard,
    Seo,
} from '@/types/public';

// Inertia's Head needs the app's head manager, which only exists inside
// a running Inertia app. Head tags are covered by the PHP tests.
vi.mock('@/components/public/seo', () => ({ default: () => null }));

// ──────────────────────────────────────────────
// 1. Fixtures
// ──────────────────────────────────────────────
const seo: Seo = {
    title: 'Website pages from real websites',
    description: 'Browse pages.',
    canonical: 'https://uigarage.test/pages',
    noindex: false,
    image: null,
    breadcrumbs: [
        { label: 'Home', href: '/' },
        { label: 'Pages', href: null },
    ],
};

const card: PageCard = {
    id: 1,
    url: '/sites/linear/home',
    path: '/',
    title: 'Linear home page',
    type: { name: 'Home', slug: 'home' },
    website: {
        name: 'Linear',
        domain: 'linear.app',
        url: '/sites/linear',
        icon: null,
    },
    industry: 'Developer tools',
    image: { src: '/storage/card.avif', width: 640, height: 480 },
    alt: 'Linear home page',
};

function props(
    items: PageCard[],
    active: Partial<BrowseFilters['active']> = {},
) {
    return {
        pages: {
            items,
            total: items.length,
            currentPage: 1,
            lastPage: 1,
            prevUrl: null,
            nextUrl: null,
        },
        filters: {
            active: {
                industry: [],
                style: [],
                color: [],
                type: [],
                ...active,
            },
            options: { industries: [], styles: [], colors: [], fonts: [] },
            types: [{ slug: 'home', name: 'Home', count: 1 }],
        },
        seo,
    };
}

// ──────────────────────────────────────────────
// 2. Browse list
// ──────────────────────────────────────────────
describe('PagesIndex', () => {
    it('renders page cards that link to the page view', () => {
        render(<PagesIndex {...props([card])} />);

        expect(screen.getByAltText('Linear home page')).toBeTruthy();
        expect(
            screen.getByRole('link', { name: /Linear/ })?.getAttribute('href'),
        ).toBe('/sites/linear/home');
        expect(screen.getByText('1 page')).toBeTruthy();
    });

    it('offers Clear filters when filters leave nothing', () => {
        render(
            <PagesIndex
                {...props([], { style: [{ slug: 'dark', name: 'Dark' }] })}
            />,
        );

        expect(screen.getByText('No pages match these filters.')).toBeTruthy();
        expect(
            screen
                .getByRole('link', { name: 'Clear filters' })
                .getAttribute('href'),
        ).toBe('/pages');
        expect(
            screen
                .getByRole('link', { name: 'Remove Dark' })
                .getAttribute('href'),
        ).toBe('/pages');
    });

    it('says plainly when nothing is published yet', () => {
        render(<PagesIndex {...props([])} />);

        expect(
            screen.getByText(
                'No pages here yet. New ones are added after review.',
            ),
        ).toBeTruthy();
    });

    it('uses the page type in the heading', () => {
        render(
            <PagesIndex
                {...props([card], { type: [{ slug: 'home', name: 'Home' }] })}
            />,
        );

        expect(
            screen.getByRole('heading', { level: 1, name: 'Home pages' }),
        ).toBeTruthy();
    });
});

describe('Word search and sort', () => {
    it('names the words in the heading and in a removable Says pill', () => {
        render(<PagesIndex {...props([card])} search="pricing" />);

        expect(
            screen.getByRole('heading', {
                level: 1,
                name: 'Pages that say "pricing"',
            }),
        ).toBeTruthy();
        expect(screen.getAllByText('Says: pricing').length).toBeGreaterThan(0);
        for (const link of screen.getAllByRole('link', {
            name: 'Remove the words pricing',
        })) {
            expect(link.getAttribute('href')).toBe('/pages');
        }
    });

    it('offers Section type first when sections are filterable', () => {
        const base = props([card]);
        render(
            <PagesIndex
                {...base}
                filters={{
                    ...base.filters,
                    options: {
                        ...base.filters.options,
                        sections: [
                            {
                                slug: 'hero',
                                name: 'Hero',
                                count: 4,
                                group: 'Top',
                            },
                        ],
                    },
                }}
            />,
        );

        const pills = screen
            .getByRole('toolbar', { name: 'Filters' })
            .querySelectorAll('button[aria-haspopup="dialog"]');
        expect(pills[0]?.textContent).toContain('Section type');
    });

    it('links Newest and A to Z, keeping the words', () => {
        render(<PagesIndex {...props([card])} search="pricing" sort="az" />);

        const sort = screen.getByRole('navigation', { name: 'Sort' });
        const links = [...sort.querySelectorAll('a')];
        expect(links.map((link) => link.getAttribute('href'))).toEqual([
            '/pages?q=pricing',
            '/pages?q=pricing&sort=az',
        ]);
        expect(links[1].getAttribute('aria-current')).toBe('true');
    });
});

describe('FilterBar multi-select', () => {
    it('gives each picked value a tag that removes only itself', () => {
        render(
            <PagesIndex
                {...props([card], {
                    color: [
                        { slug: 'blue', name: 'Blue' },
                        { slug: 'green', name: 'Green' },
                    ],
                })}
            />,
        );

        expect(
            screen
                .getByRole('link', { name: 'Remove Blue' })
                .getAttribute('href'),
        ).toBe('/pages?color=green');
        expect(
            screen
                .getByRole('link', { name: 'Remove Green' })
                .getAttribute('href'),
        ).toBe('/pages?color=blue');
    });
});

describe('FilterBar fonts', () => {
    it('shows the Font pill only once a capture found fonts', () => {
        const { rerender } = render(<PagesIndex {...props([card])} />);
        expect(screen.queryByRole('button', { name: /^Font/ })).toBeNull();

        const base = props([card]);
        const fonts: FilterOption[] = [
            { slug: 'inter', name: 'Inter', count: 3, group: 'Google Fonts' },
        ];
        rerender(
            <PagesIndex
                {...base}
                filters={{
                    ...base.filters,
                    options: { ...base.filters.options, fonts },
                }}
            />,
        );
        expect(screen.getByRole('button', { name: /^Font/ })).toBeTruthy();
    });

    it('keeps a picked font as a removable tag', () => {
        render(
            <PagesIndex
                {...props([card], { font: [{ slug: 'inter', name: 'Inter' }] })}
            />,
        );

        expect(
            screen
                .getByRole('link', { name: 'Remove Inter' })
                .getAttribute('href'),
        ).toBe('/pages');
    });
});

describe('pillLabel', () => {
    it('names one value and counts the rest', () => {
        expect(pillLabel('Color', [])).toBe('Color');
        expect(pillLabel('Color', [{ name: 'Blue' }])).toBe('Color: Blue');
        expect(
            pillLabel('Color', [
                { name: 'Blue' },
                { name: 'Green' },
                { name: 'Red' },
            ]),
        ).toBe('Color: Blue +2');
    });
});

// ──────────────────────────────────────────────
// 3. groupOptions
// ──────────────────────────────────────────────
describe('groupOptions', () => {
    it('starts a new group when the parent changes', () => {
        const groups = groupOptions([
            {
                key: 'a',
                label: 'Payments',
                text: 'Payments',
                href: '#',
                count: 1,
                group: 'Finance',
                picked: false,
            },
            {
                key: 'b',
                label: 'Banking',
                text: 'Banking',
                href: '#',
                count: 1,
                group: 'Finance',
                picked: false,
            },
            {
                key: 'c',
                label: 'CRM',
                text: 'CRM',
                href: '#',
                count: 1,
                group: 'Software',
                picked: false,
            },
        ]);

        expect(groups.map((group) => group.name)).toEqual([
            'Finance',
            'Software',
        ]);
        expect(groups[0].items).toHaveLength(2);
    });
});
