/**
 * Public section pages tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures      - a card, hub props, a section
 * 2. Hub           - empty state with Clear filters, cards with alt text
 * 3. Section page  - device tabs only for devices with images
 * 4. groupOptions  - industries grouped under their parent
 * ---------------------------------------------------------
 */

import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { groupOptions } from '@/components/public/filter-bar';
import SectionsHub from '@/pages/sections/index';
import { DeviceViewer } from '@/pages/sections/show';
import type {
    HubFilters,
    SectionCard,
    SectionDetail,
    Seo,
} from '@/types/public';

// Inertia's Head needs the app's head manager, which only exists inside
// a running Inertia app. Head tags are covered by the PHP tests (seo props).
vi.mock('@/components/public/seo', () => ({ default: () => null }));

// ──────────────────────────────────────────────
// 1. Fixtures
// ──────────────────────────────────────────────
const seo: Seo = {
    title: 'Hero sections from real websites',
    description: 'Browse hero sections.',
    canonical: 'https://uigarage.test/sections/hero',
    noindex: false,
    image: null,
    breadcrumbs: [
        { label: 'Home', href: '/' },
        { label: 'Hero', href: null },
    ],
};

const card: SectionCard = {
    id: 1,
    url: '/sites/linear/home/hero',
    title: 'Hero',
    type: { name: 'Hero', slug: 'hero' },
    website: { name: 'Linear', domain: 'linear.app' },
    industry: 'Developer tools',
    image: { src: '/storage/hero.webp', width: 480, height: 267 },
    alt: 'Hero section, Linear',
};

function filters(active: Partial<HubFilters['active']> = {}): HubFilters {
    return {
        active: {
            industry: null,
            style: null,
            color: null,
            device: null,
            ...active,
        },
        options: { industries: [], styles: [], colors: [], devices: [] },
        baseUrl: '/sections/hero',
    };
}

function hubProps(
    items: SectionCard[],
    active: Partial<HubFilters['active']> = {},
) {
    return {
        type: { name: 'Hero', slug: 'hero' },
        sections: {
            items,
            total: items.length,
            currentPage: 1,
            lastPage: 1,
            prevUrl: null,
            nextUrl: null,
        },
        filters: filters(active),
        types: [],
        seo,
    };
}

const detail: SectionDetail = {
    id: 1,
    url: '/sites/linear/home/hero',
    title: 'Hero',
    description: null,
    type: { name: 'Hero', slug: 'hero' },
    website: { name: 'Linear', domain: 'linear.app' },
    page: { path: '/', liveUrl: 'https://linear.app', type: 'Home' },
    devices: [{ device: 'desktop', src: '/d.webp', width: 1440, height: 800 }],
    tags: [],
    colors: { palette: [], hues: [] },
    watermarked: true,
};

// ──────────────────────────────────────────────
// 2. Hub
// ──────────────────────────────────────────────
describe('Sections hub', () => {
    it('shows the empty state with a Clear filters link when filters match nothing', () => {
        render(
            <SectionsHub
                {...hubProps([], { style: { slug: 'dark', name: 'Dark' } })}
            />,
        );

        expect(
            screen.getByText('No sections match these filters.'),
        ).toBeTruthy();
        expect(
            screen
                .getByRole('link', { name: 'Clear filters' })
                .getAttribute('href'),
        ).toBe('/sections/hero');
    });

    it('says nothing is published yet when there are no filters', () => {
        render(<SectionsHub {...hubProps([])} />);

        expect(screen.getByText(/No sections here yet/)).toBeTruthy();
        expect(
            screen.queryByRole('link', { name: 'Clear filters' }),
        ).toBeNull();
    });

    it('renders cards with alt text and image sizes', () => {
        render(<SectionsHub {...hubProps([card])} />);

        const image = screen.getByAltText('Hero section, Linear');
        expect(image.getAttribute('width')).toBe('480');
        expect(image.getAttribute('loading')).toBe('eager');
        expect(
            screen.getByRole('heading', { level: 1, name: 'Hero sections' }),
        ).toBeTruthy();
    });
});

// ──────────────────────────────────────────────
// 3. Section page
// ──────────────────────────────────────────────
describe('DeviceViewer', () => {
    it('hides device tabs when only one device has an image', () => {
        render(<DeviceViewer section={detail} />);

        expect(screen.queryByRole('tablist')).toBeNull();
        expect(
            screen.getByAltText(/Hero section, Linear, Desktop/),
        ).toBeTruthy();
    });

    it('shows a tab per device with an image and switches between them', async () => {
        const section: SectionDetail = {
            ...detail,
            devices: [
                ...detail.devices,
                { device: 'mobile', src: '/m.webp', width: 1170, height: 2000 },
            ],
        };
        render(<DeviceViewer section={section} />);

        expect(
            screen.getAllByRole('tab').map((tab) => tab.textContent),
        ).toEqual(['Desktop', 'Mobile']);
        await userEvent.click(screen.getByRole('tab', { name: 'Mobile' }));
        expect(screen.getByAltText(/Mobile/).getAttribute('src')).toBe(
            '/m.webp',
        );
    });
});

// ──────────────────────────────────────────────
// 4. groupOptions
// ──────────────────────────────────────────────
describe('groupOptions', () => {
    it('starts a new heading each time the parent changes', () => {
        const groups = groupOptions([
            {
                key: 'a',
                label: 'Payments',
                href: '#',
                count: 2,
                group: 'Finance',
            },
            {
                key: 'b',
                label: 'Banking',
                href: '#',
                count: 1,
                group: 'Finance',
            },
            {
                key: 'c',
                label: 'Design tools',
                href: '#',
                count: 3,
                group: 'Software',
            },
        ]);

        expect(groups.map((group) => [group.name, group.items.length])).toEqual(
            [
                ['Finance', 2],
                ['Software', 1],
            ],
        );
    });
});
