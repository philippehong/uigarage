/**
 * PublicLayout tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures   - usePage and router mocks
 * 2. Top bar search - trigger shown off home, hidden on home
 * 3. Hotkeys    - Cmd K and "/" open the global search dialog
 * 4. Pro        - Pricing link or Pro badge once pro-billing is on
 * ---------------------------------------------------------
 */

import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import PublicLayout from '@/layouts/public-layout';

// ──────────────────────────────────────────────
// 1. Fixtures
// ──────────────────────────────────────────────
const { visit, page } = vi.hoisted(() => ({
    visit: vi.fn(),
    page: { url: '/', props: {} as Record<string, unknown> },
}));

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    usePage: () => page,
    router: { get: visit, on: () => () => undefined },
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

function at(url: string, props: Record<string, unknown> = {}) {
    page.url = url;
    page.props = { auth: { user: null }, ...props };
}

beforeEach(() => {
    visit.mockReset();
    // The dialog loads suggestions as soon as it opens.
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
// 2. Top bar search
// ──────────────────────────────────────────────
describe('top bar search', () => {
    it('shows on inner pages, in the bar and the phone row', () => {
        at('/pages');
        render(<PublicLayout>content</PublicLayout>);

        expect(
            document.querySelectorAll('[data-search-trigger="nav"]'),
        ).toHaveLength(2);
    });

    it('is hidden on home, which has its own big search', () => {
        at('/');
        render(<PublicLayout>content</PublicLayout>);

        expect(document.querySelector('[data-search-trigger]')).toBeNull();
    });

    it('opens the search dialog', () => {
        at('/pages');
        render(<PublicLayout>content</PublicLayout>);

        fireEvent.click(
            document.querySelector('[data-search-trigger]') as HTMLElement,
        );

        expect(screen.getByRole('dialog')).toBeTruthy();
    });
});

// ──────────────────────────────────────────────
// 3. Hotkeys
// ──────────────────────────────────────────────
describe('hotkeys', () => {
    it('opens with Cmd K', () => {
        at('/');
        render(<PublicLayout>content</PublicLayout>);

        fireEvent.keyDown(window, { key: 'k', metaKey: true });

        expect(screen.getByRole('dialog')).toBeTruthy();
    });

    it('opens with "/" but not while typing in a field', () => {
        at('/');
        render(
            <PublicLayout>
                <input aria-label="Other field" />
            </PublicLayout>,
        );

        fireEvent.keyDown(screen.getByLabelText('Other field'), { key: '/' });
        expect(screen.queryByRole('dialog')).toBeNull();

        fireEvent.keyDown(document.body, { key: '/' });
        expect(screen.getByRole('dialog')).toBeTruthy();
    });
});

// ──────────────────────────────────────────────
// 4. Pro
// ──────────────────────────────────────────────
describe('pro billing links', () => {
    it('hides Pricing while the flag is off', () => {
        at('/pages');
        render(<PublicLayout>page</PublicLayout>);
        expect(screen.queryByRole('link', { name: 'Pricing' })).toBeNull();
    });

    it('shows Pricing to visitors and free members', () => {
        at('/pages', {
            active_flags: ['pro-billing'],
            auth: { user: { id: 1 }, plan: 'free' },
        });
        render(<PublicLayout>page</PublicLayout>);
        expect(
            screen.getByRole('link', { name: 'Pricing' }).getAttribute('href'),
        ).toBe('/pricing');
        expect(
            screen.queryByRole('link', { name: 'Pro plan, billing' }),
        ).toBeNull();
    });

    it('shows a Pro badge instead to Pro members', () => {
        at('/pages', {
            active_flags: ['pro-billing'],
            auth: { user: { id: 1 }, plan: 'pro' },
        });
        render(<PublicLayout>page</PublicLayout>);
        expect(screen.queryByRole('link', { name: 'Pricing' })).toBeNull();
        expect(
            screen
                .getByRole('link', { name: 'Pro plan, billing' })
                .getAttribute('href'),
        ).toBe('/settings/billing');
    });
});
