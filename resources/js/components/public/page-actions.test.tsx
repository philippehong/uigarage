/**
 * PageActions tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Mocks & fixtures - flags, toast, full page download, a guide
 * 2. Style guide card - swatches, fonts, link, hidden without a guide
 * 3. Copy DESIGN.md   - locked for free, fetched and copied for Pro
 * 4. Download PNG     - stitched for free, server file for Pro
 * 5. Save and Pro line
 * ---------------------------------------------------------
 */

import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import PageActions from '@/components/public/page-actions';
import type { PageDevice, StyleGuidePreview } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Mocks & fixtures
// ──────────────────────────────────────────────
const flags = vi.hoisted(() => ({ billing: true }));
vi.mock('@/lib/feature-flags', () => ({
    useFlag: (name: string) => (name === 'pro-billing' ? flags.billing : true),
}));

const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn() }));
vi.mock('sonner', () => ({ toast }));

const fullPage = vi.hoisted(() => ({ downloadFullPage: vi.fn() }));
vi.mock('@/lib/full-page-image', () => fullPage);

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    usePage: () => ({ props: { active_flags: ['pro-billing', 'saves'] } }),
    Link: ({
        href,
        children,
        ...rest
    }: {
        href: string;
        children: unknown;
    }) => (
        <a href={href} {...rest}>
            {children as never}
        </a>
    ),
}));

const guide: StyleGuidePreview = {
    href: '/sites/acme/style-guide',
    colors: ['#111111', '#FFFFFF', '#F4F4F5'],
    color_count: 9,
    fonts: ['Cal Sans', 'Inter'],
    font_count: 2,
    design_md: null,
};

const device: PageDevice = {
    device: 'desktop',
    label: 'Desktop',
    width: 1440,
    height: 3000,
    tiles: [],
    download: null,
};

function box(overrides: Partial<Parameters<typeof PageActions>[0]> = {}) {
    return render(
        <PageActions
            pageId={7}
            pageLabel="Acme home page"
            websiteName="Acme"
            styleGuide={guide}
            device={device}
            saves={null}
            {...overrides}
        />,
    );
}

// jsdom has no clipboard and no ClipboardItem, so copyText() takes the
// plain writeText path.
function stubClipboard(writeText: ReturnType<typeof vi.fn>) {
    Object.defineProperty(navigator, 'clipboard', {
        value: { writeText },
        configurable: true,
    });
}

beforeEach(() => {
    flags.billing = true;
    toast.success.mockClear();
    toast.error.mockClear();
    fullPage.downloadFullPage.mockReset();
});

afterEach(() => {
    vi.unstubAllGlobals();
});

// ──────────────────────────────────────────────
// 2. Style guide card
// ──────────────────────────────────────────────
describe('style guide card', () => {
    it('shows real swatches and fonts and links to the guide', () => {
        box();

        const link = screen.getByRole('link', { name: /View style guide/ });
        expect(link.getAttribute('href')).toBe('/sites/acme/style-guide');
        expect(screen.getByText('Acme style guide')).toBeTruthy();
        expect(screen.getByText('9 colours, 2 fonts')).toBeTruthy();
        expect(
            screen.getByRole('img', {
                name: 'Colours: #111111, #FFFFFF, #F4F4F5',
            }),
        ).toBeTruthy();
        expect(screen.getByText('Cal Sans')).toBeTruthy();
        expect(screen.getByText('Inter')).toBeTruthy();
    });

    it('leaves out the card and Copy DESIGN.md without a guide', () => {
        box({ styleGuide: null });

        expect(screen.queryByText(/style guide/i)).toBeNull();
        expect(screen.queryByText('Copy DESIGN.md')).toBeNull();
        expect(screen.getByText('Download PNG')).toBeTruthy();
    });
});

// ──────────────────────────────────────────────
// 3. Copy DESIGN.md
// ──────────────────────────────────────────────
describe('Copy DESIGN.md', () => {
    it('is locked behind Pro for free visitors', () => {
        box();

        const button = screen.getByRole('button', { name: /Copy DESIGN.md/ });
        expect(button.textContent).toContain('(Pro)');
    });

    it('fetches DESIGN.md and copies it for Pro', async () => {
        const fetchMock = vi
            .fn()
            .mockResolvedValue(new Response('# Acme design', { status: 200 }));
        const writeText = vi.fn().mockResolvedValue(undefined);
        vi.stubGlobal('fetch', fetchMock);
        stubClipboard(writeText);

        box({
            styleGuide: {
                ...guide,
                design_md: '/sites/acme/style-guide/design-md',
            },
        });
        await userEvent.click(
            screen.getByRole('button', { name: 'Copy DESIGN.md' }),
        );

        expect(fetchMock).toHaveBeenCalledWith(
            '/sites/acme/style-guide/design-md',
            { credentials: 'same-origin' },
        );
        expect(writeText).toHaveBeenCalledWith('# Acme design');
        expect(toast.success).toHaveBeenCalledWith(
            'DESIGN.md copied. Paste it into your AI tool.',
        );
    });

    it('says so when DESIGN.md cannot be fetched', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn().mockResolvedValue(new Response('', { status: 403 })),
        );
        stubClipboard(vi.fn().mockResolvedValue(undefined));

        box({
            styleGuide: {
                ...guide,
                design_md: '/sites/acme/style-guide/design-md',
            },
        });
        await userEvent.click(
            screen.getByRole('button', { name: 'Copy DESIGN.md' }),
        );

        expect(toast.error).toHaveBeenCalledWith(
            'DESIGN.md could not be copied. Try again.',
        );
    });
});

// ──────────────────────────────────────────────
// 4. Download PNG
// ──────────────────────────────────────────────
describe('Download PNG', () => {
    it('stitches the full page for free visitors', async () => {
        fullPage.downloadFullPage.mockResolvedValue(undefined);
        box();

        await userEvent.click(
            screen.getByRole('button', {
                name: 'Download the full desktop page as a PNG',
            }),
        );

        expect(fullPage.downloadFullPage).toHaveBeenCalledWith(
            device,
            'Acme home page',
        );
        expect(screen.queryByText('HD')).toBeNull();
    });

    it('marks the clean HD file for Pro and skips stitching', async () => {
        box({ device: { ...device, download: '/downloads/pages/7/desktop' } });

        expect(screen.getByText('HD')).toBeTruthy();
        await userEvent.click(
            screen.getByRole('button', {
                name: 'Download the full desktop page as a PNG',
            }),
        );
        expect(fullPage.downloadFullPage).not.toHaveBeenCalled();
    });
});

// ──────────────────────────────────────────────
// 5. Save and Pro line
// ──────────────────────────────────────────────
describe('Save and the Pro line', () => {
    it('shows Save when saves are on, and the Pro line for free visitors', () => {
        box({
            saves: { can_save: false, collections: [], saved: {} },
        });

        expect(screen.getByRole('button', { name: /Save/ })).toBeTruthy();
        expect(
            screen.getByText(/Pro adds DESIGN.md, saves and clean HD images/),
        ).toBeTruthy();
        expect(
            screen.getByRole('link', { name: 'See Pro' }).getAttribute('href'),
        ).toBe('/pricing');
    });

    it('hides the Pro line for Pro', () => {
        box({ device: { ...device, download: '/downloads/pages/7/desktop' } });
        expect(screen.queryByText(/Pro adds/)).toBeNull();
    });

    it('hides the Pro line when billing is off', () => {
        flags.billing = false;
        box();
        expect(screen.queryByText(/Pro adds/)).toBeNull();
    });
});
