/**
 * Page view tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures      - a page with two sections
 * 2. outlineStyle  - box to percentages, outlineCorners for rounding
 * 3. PageView      - outlines, list, device tabs, empty and preparing states
 * 4. Anchor        - #slug highlights the section
 * 5. Categories    - each group under its title
 * 6. SiblingNav    - previous and next page of the website
 * 7. Header        - website icon, live link with its icon
 * 8. SocialPreview - OG card shown only when the page has social data
 * 9. Matches       - strip, marked sections, steps and the way back
 * 10. PageActions   - the action box with the style guide teaser
 * ---------------------------------------------------------
 */

import { act, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { outlineCorners, outlineStyle } from '@/components/public/page-canvas';
import PageView, { livePath } from '@/pages/sites/page';
import type { PageDetail, PageSection, Seo } from '@/types/public';

vi.mock('@/components/public/seo', () => ({ default: () => null }));

// Release flags read Inertia's shared props, which a unit test has none
// of. `flags.styleGuides` turns the style-guides flag on per test.
const flags = vi.hoisted(() => ({ styleGuides: false }));
vi.mock('@/lib/feature-flags', () => ({
    useFlag: () => flags.styleGuides,
}));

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
                src: `/storage/${slug}.avif`,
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
        path: '/',
        description: null,
        liveUrl: 'https://acme.test',
        type: { name: 'Home', slug: 'home' },
        website: {
            name: 'Acme',
            domain: 'acme.test',
            url: '/sites/acme',
            icon: '/storage/sites/1/icon.png',
        },
        facets: [
            {
                label: 'Page type',
                items: [{ label: 'Home', href: '/pages/home', swatch: null }],
            },
            {
                label: 'Style',
                items: [
                    {
                        label: 'Modern',
                        href: '/pages?style=modern',
                        swatch: null,
                    },
                    {
                        label: 'Retro',
                        href: '/pages?style=retro',
                        swatch: null,
                    },
                ],
            },
        ],
        siblings: { previous: null, next: null },
        social: null,
        devices: [
            {
                device: 'desktop',
                label: 'Desktop',
                width: 1440,
                height: 4000,
                tiles: [
                    { src: '/t0.avif', top: 0, height: 3000 },
                    { src: '/t1.avif', top: 3000, height: 1000 },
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

describe('outlineCorners', () => {
    const page = { width: 1440, height: 4000 };

    it('rounds the top corners of a full-width first section', () => {
        expect(
            outlineCorners({ x: 0, y: 0, width: 1440, height: 80 }, page),
        ).toBe('rounded-tl-lg rounded-tr-lg');
    });

    it('rounds the bottom corners of a full-width last section', () => {
        expect(
            outlineCorners({ x: 0, y: 3600, width: 1440, height: 400 }, page),
        ).toBe('rounded-bl-lg rounded-br-lg');
    });

    it('leaves a section in the middle or inset square', () => {
        expect(
            outlineCorners({ x: 0, y: 900, width: 1440, height: 600 }, page),
        ).toBe('');
        expect(
            outlineCorners({ x: 120, y: 0, width: 1200, height: 80 }, page),
        ).toBe('');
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
        // decorative parts of the same picture). The website icon in the
        // header is not a tile, so it is left out of the count.
        expect(
            container.querySelectorAll(
                'img:not([data-testid="site-icon-image"])',
            ),
        ).toHaveLength(2);
    });

    it('shows the TLDR under the heading only when there is one', () => {
        const tldr =
            'Acme Home is the home page of Acme, at acme.test. It has 2 sections.';
        const { rerender } = render(
            <PageView page={page({ description: tldr })} seo={seo} />,
        );
        expect(screen.getByText(tldr)).toBeTruthy();

        rerender(<PageView page={page()} seo={seo} />);
        expect(screen.queryByText(tldr)).toBeNull();
    });

    it('offers a full page download in the section list', () => {
        render(<PageView page={page()} seo={seo} />);

        // One in the desktop panel, one in the phone sheet trigger area.
        expect(
            screen.getAllByRole('button', {
                name: 'Download the full desktop page',
            }).length,
        ).toBeGreaterThan(0);
    });

    it('keeps section rows and their buttons compact', () => {
        render(<PageView page={page()} seo={seo} />);
        const row = screen
            .getByText('2 sections')
            .closest('nav')
            ?.querySelector('li');

        expect(row?.className).toContain('py-1');
        row?.querySelectorAll('button').forEach((button) => {
            expect(button.className).toContain('h-7');
            expect(button.className).not.toContain('h-9');
        });
    });

    it('highlights a section row on hover unless it is active', () => {
        render(<PageView page={page()} seo={seo} />);
        const row = screen
            .getByText('2 sections')
            .closest('nav')
            ?.querySelector('li');

        expect(row?.className).toContain('hover:bg-surface-muted');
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
        const tab = screen.getByRole('tab', { name: /Mobile/ });
        // Each tab carries its device icon next to the label.
        expect(tab.querySelector('svg')).not.toBeNull();
        await userEvent.click(tab);

        expect(tab?.getAttribute('aria-selected')).toBe('true');
        // No section has a mobile box, so nothing is outlined there.
        expect(screen.queryAllByRole('region')).toHaveLength(0);
    });

    it('hides outlines until hover, so the design shows clean', () => {
        render(<PageView page={page()} seo={seo} />);

        // The label inside the hero's outline (the side list repeats it).
        const label = document.getElementById('hero')?.querySelector('span');
        expect(label?.className).toContain('opacity-0');
        expect(label?.className).toContain('group-hover:opacity-100');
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
// 5. Categories
// ──────────────────────────────────────────────
describe('page categories', () => {
    it('shows each category under its own title', () => {
        render(<PageView page={page()} seo={seo} />);

        const terms = screen.getAllByRole('term').map((el) => el.textContent);
        expect(terms).toEqual(['Page type', 'Style']);
        expect(
            screen.getByRole('link', { name: 'Retro' }).getAttribute('href'),
        ).toBe('/pages?style=retro');
    });

    it('leaves the block out when the page has no categories', () => {
        render(<PageView page={page({ facets: [] })} seo={seo} />);

        expect(screen.queryAllByRole('term')).toHaveLength(0);
    });
});

// ──────────────────────────────────────────────
// 6. SiblingNav
// ──────────────────────────────────────────────
describe('previous and next page', () => {
    it('links both sides with the page names', () => {
        render(
            <PageView
                page={page({
                    siblings: {
                        previous: {
                            label: 'Pricing',
                            url: '/sites/acme/pricing',
                        },
                        next: { label: 'About', url: '/sites/acme/about' },
                    },
                })}
                seo={seo}
            />,
        );

        const nav = screen.getByRole('navigation', {
            name: 'Other pages of this website',
        });
        const links = nav.querySelectorAll('a');
        expect(links).toHaveLength(2);
        expect(links[0].getAttribute('href')).toBe('/sites/acme/pricing');
        expect(links[0].textContent).toContain('Pricing');
        expect(links[1].getAttribute('href')).toBe('/sites/acme/about');
        expect(links[1].textContent).toContain('About');
    });

    it('shows only the side that exists', () => {
        render(
            <PageView
                page={page({
                    siblings: {
                        previous: null,
                        next: { label: 'About', url: '/sites/acme/about' },
                    },
                })}
                seo={seo}
            />,
        );

        expect(screen.queryByText('Previous page:')).toBeNull();
        expect(screen.getByText('Next page:')).toBeTruthy();
    });

    it('hides the nav on a single-page website', () => {
        render(<PageView page={page()} seo={seo} />);

        expect(
            screen.queryByRole('navigation', {
                name: 'Other pages of this website',
            }),
        ).toBeNull();
    });
});

// ──────────────────────────────────────────────
// 7. Header
// ──────────────────────────────────────────────
describe('Header', () => {
    it('shows the website icon and an external icon on the live link', () => {
        const { container } = render(<PageView page={page()} seo={seo} />);

        const icon = container.querySelector('[data-testid="site-icon-image"]');
        expect(icon?.getAttribute('src')).toBe('/storage/sites/1/icon.png');

        const live = screen.getByRole('link', { name: /Visit live page/ });
        expect(live.getAttribute('target')).toBe('_blank');
        expect(live.querySelector('svg')).toBeTruthy();
    });

    it('names the live link by its address, not the site title', () => {
        render(<PageView page={{ ...page(), path: '/pricing' }} seo={seo} />);

        const live = screen.getByRole('link', { name: /Visit live page/ });
        expect(live.textContent).toContain('acme.test/pricing');
    });
});

describe('livePath', () => {
    it('shows only the domain for the home page', () => {
        expect(livePath('acme.test', '/')).toBe('acme.test');
        expect(livePath('acme.test', '/features/copilot')).toBe(
            'acme.test/features/copilot',
        );
    });
});

// ──────────────────────────────────────────────
// 8. SocialPreview
// ──────────────────────────────────────────────
describe('SocialPreview', () => {
    it('shows the OG image, title and text as a shared link would', () => {
        render(
            <PageView
                page={page({
                    social: {
                        image: { src: '/og.avif', width: 1200, height: 630 },
                        title: 'Acme pricing',
                        description: 'Plans for every team.',
                        domain: 'acme.test',
                    },
                })}
                seo={seo}
            />,
        );

        // Drawn twice: beside the title on desktop, under the screenshot
        // on phones (CSS shows one). Each copy has its own heading id.
        const headings = screen.getAllByRole('heading', {
            name: 'Social preview',
        });
        expect(headings).toHaveLength(2);
        expect(headings[0].id).not.toBe(headings[1].id);
        const image = screen.getAllByAltText('Share image: Acme pricing')[0];
        expect(image.getAttribute('src')).toBe('/og.avif');
        expect(image.getAttribute('width')).toBe('1200');
        expect(screen.getAllByText('Plans for every team.')).toHaveLength(2);
    });

    it('shows no card when the page has no social data', () => {
        render(<PageView page={page()} seo={seo} />);

        expect(
            screen.queryByRole('heading', { name: 'Social preview' }),
        ).toBeNull();
    });
});

// ──────────────────────────────────────────────
// 9. Matches
// ──────────────────────────────────────────────
// Arriving from a word search: the strip names the words and the count,
// the matching sections keep their quote, and Back goes to the list.
describe('Matches', () => {
    const matches = {
        label: 'Says: billing',
        sections: [
            { slug: 'hero', snippet: 'Simple billing for teams' },
            { slug: 'pricing-table', snippet: 'Billing every month' },
        ],
        back: '/pages?q=billing',
    };

    it('shows the strip with the words, the count and the way back', () => {
        render(<PageView page={page()} seo={seo} matches={matches} />);

        const strip = screen.getByRole('region', {
            name: 'Matches on this page',
        });
        expect(strip.textContent).toContain('Says: billing');
        expect(strip.textContent).toContain('Section 1 of 2');
        expect(
            screen
                .getByRole('link', { name: 'Back to results' })
                .getAttribute('href'),
        ).toBe('/pages?q=billing');
        expect(
            screen
                .getByRole('link', { name: 'Stop showing matches' })
                .getAttribute('href'),
        ).toBe('/sites/acme/home');
    });

    it('marks the searched word in the quotes', () => {
        const { container } = render(
            <PageView page={page()} seo={seo} matches={matches} />,
        );

        const marks = [...container.querySelectorAll('mark')].map(
            (mark) => mark.textContent,
        );
        expect(marks.length).toBeGreaterThan(0);
        expect(marks.every((text) => text?.toLowerCase() === 'billing')).toBe(
            true,
        );
    });

    it('steps to the next match and sets the address', async () => {
        render(<PageView page={page()} seo={seo} matches={matches} />);

        await userEvent.click(
            screen.getByRole('button', { name: 'Next match' }),
        );

        expect(window.location.hash).toBe('#pricing-table');
        expect(
            screen.getByRole('region', { name: 'Matches on this page' })
                .textContent,
        ).toContain('Section 2 of 2');
    });

    it('says when the words are only in the page title', () => {
        render(
            <PageView
                page={page()}
                seo={seo}
                matches={{ ...matches, sections: [] }}
            />,
        );

        expect(
            screen.getByText('Only in the page title, not in a section'),
        ).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Next match' })).toBeNull();
    });

    it('shows no strip on a plain visit', () => {
        render(<PageView page={page()} seo={seo} />);

        expect(
            screen.queryByRole('region', { name: 'Matches on this page' }),
        ).toBeNull();
    });
});

// ──────────────────────────────────────────────
// 10. PageActions
// ──────────────────────────────────────────────
describe('PageActions in the page view', () => {
    afterEach(() => {
        flags.styleGuides = false;
    });

    const guide = {
        href: '/sites/acme/style-guide',
        colors: ['#111111'],
        color_count: 1,
        fonts: ['Inter'],
        font_count: 1,
        design_md: null,
    };

    it('shows the style guide teaser when the flag is on', () => {
        flags.styleGuides = true;
        render(<PageView page={page()} seo={seo} style_guide={guide} />);

        expect(
            screen.getByRole('group', { name: 'Use this page' }),
        ).toBeTruthy();
        expect(
            screen
                .getByRole('link', { name: /View style guide/ })
                .getAttribute('href'),
        ).toBe('/sites/acme/style-guide');
    });

    it('keeps the box but drops the teaser when the flag is off', () => {
        render(<PageView page={page()} seo={seo} style_guide={guide} />);

        expect(
            screen.getByRole('group', { name: 'Use this page' }),
        ).toBeTruthy();
        expect(
            screen.queryByRole('link', { name: /View style guide/ }),
        ).toBeNull();
    });
});
