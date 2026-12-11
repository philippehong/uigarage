/**
 * Page view tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures      - a page with two sections
 * 2. outlineStyle  - box to percentages
 * 3. PageView      - outlines, list, device tabs, empty and preparing states
 * 4. Anchor        - #slug highlights the section
 * 5. Spec 004      - tag labels, device icons, prev/next, hover outlines
 * ---------------------------------------------------------
 */

import { act, fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { outlineStyle } from '@/components/public/page-canvas';
import PageView from '@/pages/sites/page';
import type { PageDetail, PageSection, Seo } from '@/types/public';

vi.mock('@/components/public/seo', () => ({ default: () => null }));

// ──────────────────────────────────────────────
// 1. Fixtures
// ──────────────────────────────────────────────
const seo: Seo = {
    title: 'Acme home page',
    description: 'Acme',
    canonical: 'https://uigarage.test/sites/acme/home',
    noindex: false,
    image: null,
    breadcrumbs: [],
};

function section(slug: string, position: number, y: number): PageSection {
    return {
        slug,
        position,
        title: null,
        description: null,
        type: { name: slug === 'hero' ? 'Hero' : 'Pricing table', slug },
        styles: [],
        keywords: [],
        palette: [],
        boxes: { desktop: { x: 0, y, width: 1440, height: 1000 } },
        images: {
            desktop: {
                src: `/storage/${slug}.webp`,
                width: 1440,
                height: 1000,
            },
        },
        copy: {},
    };
}

function page(overrides: Partial<PageDetail> = {}): PageDetail {
    return {
        id: 1,
        url: '/sites/acme/home',
        title: 'Acme home page',
        label: 'Acme home page',
        description: null,
        liveUrl: 'https://acme.test',
        type: { name: 'Home', slug: 'home' },
        website: { name: 'Acme', domain: 'acme.test', url: '/sites/acme' },
        tagGroups: [
            {
                label: 'Page type',
                tags: [{ label: 'Home', href: '/pages/home' }],
            },
            {
                label: 'Style',
                tags: [
                    { label: 'Modern', href: '/pages?style=modern' },
                    { label: 'Retro', href: '/pages?style=retro' },
                ],
            },
        ],
        previous: null,
        next: { title: 'Pricing', url: '/sites/acme/pricing' },
        hues: [],
        devices: [
            {
                device: 'desktop',
                label: 'Desktop',
                width: 1440,
                height: 4000,
                tiles: [
                    { src: '/t0.webp', top: 0, height: 3000 },
                    { src: '/t1.webp', top: 3000, height: 1000 },
                ],
            },
        ],
        sections: [section('hero', 1, 0), section('pricing-table', 2, 2000)],
        ...overrides,
    };
}

afterEach(() => {
    window.location.hash = '';
});

// ──────────────────────────────────────────────
// 2. outlineStyle
// ──────────────────────────────────────────────
describe('outlineStyle', () => {
    it('turns a CSS px box into percentages of the page', () => {
        expect(
            outlineStyle(
                { x: 144, y: 2000, width: 720, height: 1000 },
                { width: 1440, height: 4000 },
            ),
        ).toEqual({
            left: '10.0000%',
            top: '50.0000%',
            width: '50.0000%',
            height: '25.0000%',
        });
    });
});

// ──────────────────────────────────────────────
// 3. PageView
// ──────────────────────────────────────────────
describe('PageView', () => {
    it('outlines every section and lists them in order', () => {
        const { container } = render(<PageView page={page()} seo={seo} />);

        expect(screen.getAllByRole('region')).toHaveLength(2);
        expect(document.getElementById('pricing-table')).not.toBeNull();
        expect(screen.getByText('2 sections')).toBeTruthy();
        // Both tiles render; only the first has alt text (the rest are
        // decorative parts of the same picture).
        expect(container.querySelectorAll('img')).toHaveLength(2);
    });

    it('shows device tabs only with two or more devices', async () => {
        const { rerender } = render(<PageView page={page()} seo={seo} />);
        expect(screen.queryByRole('tablist')).toBeNull();

        const mobile = {
            ...page().devices[0],
            device: 'mobile' as const,
            label: 'Mobile',
            width: 390,
        };
        rerender(
            <PageView
                page={page({ devices: [page().devices[0], mobile] })}
                seo={seo}
            />,
        );
        const tab = screen.getByRole('tab', { name: 'Mobile' });
        await userEvent.click(tab);

        expect(tab?.getAttribute('aria-selected')).toBe('true');
        // No section has a mobile box, so nothing is outlined there.
        expect(screen.queryAllByRole('region')).toHaveLength(0);
    });

    it('says when there are no sections or no images yet', () => {
        render(
            <PageView page={page({ sections: [], devices: [] })} seo={seo} />,
        );

        expect(
            screen.getByText('No sections marked on this page.'),
        ).toBeTruthy();
        expect(screen.getByText(/Images are being prepared/)).toBeTruthy();
    });
});

// ──────────────────────────────────────────────
// 4. Anchor
// ──────────────────────────────────────────────
describe('section anchors', () => {
    it('highlights the section named in the hash', () => {
        Element.prototype.scrollIntoView = vi.fn();
        window.location.hash = '#pricing-table';

        render(<PageView page={page()} seo={seo} />);

        expect(
            document
                .getElementById('pricing-table')
                ?.getAttribute('data-active'),
        ).toBe('true');
        expect(
            document.getElementById('hero')?.hasAttribute('data-active'),
        ).toBe(false);
    });

    it('ignores unknown anchors', () => {
        Element.prototype.scrollIntoView = vi.fn();
        window.location.hash = '#nope';

        render(<PageView page={page()} seo={seo} />);

        expect(document.querySelector('[data-active]')).toBeNull();
    });

    it('clears the highlight after 2 seconds', () => {
        vi.useFakeTimers();
        Element.prototype.scrollIntoView = vi.fn();
        window.location.hash = '#hero';

        render(<PageView page={page()} seo={seo} />);
        act(() => {
            vi.advanceTimersByTime(2100);
        });

        expect(document.querySelector('[data-active]')).toBeNull();
        vi.useRealTimers();
    });
});

// ──────────────────────────────────────────────
// 5. Spec 004
// ──────────────────────────────────────────────
describe('page view feedback round 1', () => {
    it('labels each tag group', () => {
        render(<PageView page={page()} seo={seo} />);

        expect(screen.getByText('Page type')).toBeTruthy();
        expect(screen.getByText('Style')).toBeTruthy();
        expect(screen.getByText('Modern')).toBeTruthy();
        expect(screen.getByText('Retro')).toBeTruthy();
    });

    it('shows an icon in every device tab', () => {
        const mobile = {
            ...page().devices[0],
            device: 'mobile' as const,
            label: 'Mobile',
            width: 390,
        };
        render(
            <PageView
                page={page({ devices: [page().devices[0], mobile] })}
                seo={seo}
            />,
        );

        for (const tab of screen.getAllByRole('tab')) {
            expect(tab.querySelector('svg')).not.toBeNull();
        }
    });

    it('links to the next page with its title and hides a missing previous', () => {
        render(<PageView page={page()} seo={seo} />);

        const links = screen
            .getAllByRole('link')
            .filter(
                (link) => link.getAttribute('href') === '/sites/acme/pricing',
            );
        expect(links.length).toBeGreaterThan(0);
        expect(screen.getByText('Next page')).toBeTruthy();
        expect(screen.queryByText('Previous page')).toBeNull();
    });

    it('shows no page nav when the website has one page', () => {
        render(<PageView page={page({ next: null })} seo={seo} />);

        expect(
            screen.queryByRole('navigation', {
                name: 'Other pages of this website',
            }),
        ).toBeNull();
    });

    it('hides outlines until the matching list row is hovered', () => {
        render(<PageView page={page()} seo={seo} />);

        const outline = document.getElementById('hero');
        expect(outline?.className).toContain('border-transparent');
        expect(outline?.hasAttribute('data-highlighted')).toBe(false);

        const row = screen
            .getAllByText('1. Hero')
            .map((node) => node.closest('li'))
            .find((node) => node !== null);
        fireEvent.mouseEnter(row as HTMLElement);

        expect(outline?.getAttribute('data-highlighted')).toBe('true');
        expect(outline?.className).not.toContain('border-transparent');
    });
});
