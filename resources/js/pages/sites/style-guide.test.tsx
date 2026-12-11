/**
 * Style guide page tests
 *
 * Renders the page for a visitor (locked parts) and for Pro (all parts,
 * downloads), plus a guide with no fonts recorded yet.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures  - a small guide
 * 2. Tests     - visitor, Pro, empty fonts
 * ---------------------------------------------------------
 */

import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import type { StyleGuide } from '@/types/style-guide';
import StyleGuidePage from './style-guide';

vi.mock('@/components/public/seo', () => ({ default: () => null }));
vi.mock('@inertiajs/react', () => ({
    // Head renders its children in place, so a test can find the font
    // stylesheets the page asks for.
    Head: ({ children }: { children: React.ReactNode }) => <>{children}</>,
    // Locked controls read the shared props for the pro-billing flag.
    usePage: () => ({ props: { active_flags: ['pro-billing'] } }),
    Link: ({
        href,
        children,
        ...rest
    }: {
        href: string;
        children: React.ReactNode;
    }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
}));

// ──────────────────────────────────────────────
// 1. Fixtures
// ──────────────────────────────────────────────
const free: StyleGuide = {
    version: 1,
    website: { name: 'Stripe', domain: 'stripe.com', url: '/sites/stripe' },
    built_from: { pages: 2, sections: 9 },
    summary: 'Stripe uses Inter for headings and body text on a white surface.',
    fonts: [
        {
            name: 'Inter',
            slug: 'inter',
            source: 'google',
            source_url: 'https://fonts.google.com/specimen/Inter',
            roles: ['heading', 'body'],
            weights: [400, 600],
        },
    ],
    type_scale: null,
    colors: {
        brand: [
            {
                hex: '#635BFF',
                share: 0.08,
                uses: 4,
                bucket: 'blue',
                href: '/pages?color=blue',
            },
        ],
        text: [],
        surface: [],
        border: [],
        accent: [],
    },
    spacing: null,
    radius: null,
    shadows: null,
    buttons: null,
};

const pro: StyleGuide = {
    ...free,
    type_scale: [
        {
            role: 'h1',
            font: 'Inter',
            size: 56,
            weight: 600,
            line_height: 1.2,
            letter_spacing: -0.02,
            case: null,
            color: '#0A2540',
            sample: 'Financial infrastructure',
            specimen: '/storage/h1.avif',
        },
    ],
    spacing: { base: 8, steps: [8, 16, 24] },
    radius: [{ value: 999, label: 'pill', uses: 3 }],
    shadows: [],
    buttons: [
        {
            variant: 'filled',
            background: '#635BFF',
            color: '#FFFFFF',
            border: null,
            radius: 999,
            padding: [10, 18],
            font: 'Inter',
            font_size: 15,
            font_weight: 500,
            label: 'Start now',
            uses: 3,
        },
    ],
};

const base = {
    website: {
        name: 'Stripe',
        domain: 'stripe.com',
        icon: null,
        href: '/sites/stripe',
    },
    built_at: '2026-12-11T10:00:00Z',
    seo: {
        title: 't',
        description: 'd',
        canonical: '/',
        noindex: false,
        image: null,
        breadcrumbs: [],
    },
};

// ──────────────────────────────────────────────
// 2. Tests
// ──────────────────────────────────────────────
describe('StyleGuidePage', () => {
    it('shows free parts and locks the rest for a visitor', () => {
        render(
            <StyleGuidePage
                {...base}
                guide={free}
                locked={[
                    'type_scale',
                    'spacing',
                    'radius',
                    'shadows',
                    'buttons',
                ]}
                is_pro={false}
                downloads={[]}
            />,
        );

        expect(
            screen.getByRole('heading', { name: 'Stripe style guide' }),
        ).toBeTruthy();
        // A font name links to its font page (spec 006, US5).
        expect(
            screen.getByRole('link', { name: 'Inter' }).getAttribute('href'),
        ).toBe('/fonts/inter');
        expect(
            screen.getByRole('link', { name: /#635BFF/ }).getAttribute('href'),
        ).toBe('/pages?color=blue');
        // Locked parts link to pricing once pro-billing is on (spec 009).
        expect(screen.getAllByRole('link', { name: 'Get Pro' })).toHaveLength(
            3,
        );
        expect(screen.queryByRole('list', { name: 'Downloads' })).toBeNull();
        // Downloads show locked, opening the paywall instead of a file.
        expect(
            screen.getByRole('list', { name: 'Downloads (Pro)' }),
        ).toBeTruthy();
        expect(screen.queryByRole('link', { name: /DESIGN\.md/ })).toBeNull();
    });

    it('shows every part and the downloads for Pro', () => {
        render(
            <StyleGuidePage
                {...base}
                guide={pro}
                locked={[]}
                is_pro
                downloads={[
                    {
                        format: 'tailwind',
                        href: '/sites/stripe/style-guide/tailwind',
                    },
                ]}
            />,
        );

        // Text styles are live text now, not image crops.
        expect(screen.queryByRole('img')).toBeNull();
        expect(screen.getByText('Financial infrastructure')).toBeTruthy();
        expect(screen.getByText('56px')).toBeTruthy();
        // Inter is a Google font, so the page loads it for the preview.
        expect(
            document.querySelector(
                'link[href="https://fonts.bunny.net/css?family=inter:400,600&display=swap"]',
            ),
        ).toBeTruthy();
        // Google fonts load, so no fallback note.
        expect(screen.queryByText(/close system font/)).toBeNull();
        expect(screen.getByText('Base unit 8px')).toBeTruthy();
        expect(screen.getByText('Start now')).toBeTruthy();
        expect(screen.getByRole('link', { name: 'Tailwind CSS' })).toBeTruthy();
        expect(screen.queryByRole('link', { name: 'Get Pro' })).toBeNull();
        expect(
            screen.queryByRole('list', { name: 'Downloads (Pro)' }),
        ).toBeNull();
    });

    it('explains a guide with no style data instead of empty blocks', () => {
        render(
            <StyleGuidePage
                {...base}
                guide={{
                    ...free,
                    built_from: {
                        pages: 7,
                        sections: 55,
                        styled_pages: 0,
                        styled_sections: 0,
                    },
                }}
                locked={[]}
                is_pro
                downloads={[{ format: 'css', href: '/x' }]}
            />,
        );

        expect(screen.getByText('No style data yet')).toBeTruthy();
        expect(screen.getByText(/7 pages were captured before/)).toBeTruthy();
        expect(screen.queryByRole('heading', { name: 'Fonts' })).toBeNull();
        expect(screen.queryByRole('list', { name: 'Downloads' })).toBeNull();
    });

    it('shows no notice when only some pages lack style data', () => {
        render(
            <StyleGuidePage
                {...base}
                guide={{
                    ...free,
                    built_from: {
                        pages: 9,
                        sections: 60,
                        styled_pages: 2,
                        styled_sections: 10,
                    },
                }}
                locked={[]}
                is_pro={false}
                downloads={[]}
            />,
        );

        expect(screen.queryByText(/Built from/)).toBeNull();
        expect(screen.queryByText('No style data yet')).toBeNull();
        expect(screen.getByRole('heading', { name: 'Fonts' })).toBeTruthy();
    });

    it('explains when no font is recorded yet', () => {
        render(
            <StyleGuidePage
                {...base}
                guide={{ ...free, fonts: [] }}
                locked={[]}
                is_pro={false}
                downloads={[]}
            />,
        );

        expect(screen.getByText(/No fonts recorded yet/)).toBeTruthy();
    });

    it('notes when the site font cannot load and falls back', () => {
        render(
            <StyleGuidePage
                {...base}
                guide={{
                    ...pro,
                    fonts: [
                        {
                            name: 'Inter',
                            slug: 'inter',
                            source: 'self_hosted',
                            source_url: null,
                            roles: ['heading'],
                            weights: [600],
                        },
                    ],
                }}
                locked={[]}
                is_pro
                downloads={[]}
            />,
        );

        expect(screen.getByText(/Inter is the site's own font/)).toBeTruthy();
        expect(screen.getByText('Inter (fallback)')).toBeTruthy();
        expect(document.querySelector('link[rel="stylesheet"]')).toBeNull();
    });

    it('shows the names an editor set in admin', () => {
        render(
            <StyleGuidePage
                {...base}
                guide={{
                    ...pro,
                    fonts: [{ ...pro.fonts[0], label: 'Inter Display' }],
                    type_scale: [
                        { ...pro.type_scale![0], label: 'Hero title' },
                    ],
                    colors: {
                        ...pro.colors,
                        brand: [{ ...pro.colors.brand[0], label: 'Blurple' }],
                    },
                }}
                locked={[]}
                is_pro
                downloads={[]}
            />,
        );

        expect(
            screen
                .getByRole('link', { name: 'Inter Display' })
                .getAttribute('href'),
        ).toBe('/fonts/inter');
        expect(screen.getByText('Hero title')).toBeTruthy();
        expect(screen.getByText('Blurple')).toBeTruthy();
    });
});
