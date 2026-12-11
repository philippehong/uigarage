/**
 * PublicLayout tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures   - usePage and router mocks
 * 2. Top bar search - shown off home, hidden on home
 * 3. On /sites  - shows the current search, keeps filters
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

beforeEach(() => visit.mockReset());

// ──────────────────────────────────────────────
// 2. Top bar search
// ──────────────────────────────────────────────
describe('top bar search', () => {
    it('shows on inner pages, in the bar and the phone row', () => {
        at('/pages');
        render(<PublicLayout>content</PublicLayout>);

        expect(screen.getAllByRole('search')).toHaveLength(2);
        expect(document.getElementById('site-search-bar')).not.toBeNull();
        expect(document.getElementById('site-search-row')).not.toBeNull();
    });

    it('is hidden on home, which has its own big search', () => {
        at('/');
        render(<PublicLayout>content</PublicLayout>);

        expect(screen.queryByRole('search')).toBeNull();
    });
});

// ──────────────────────────────────────────────
// 3. On /sites
// ──────────────────────────────────────────────
describe('on /sites', () => {
    it('shows the current search and keeps the picked filters', () => {
        at('/sites?industry=fintech&q=stripe', {
            search: 'stripe',
            filters: {
                active: {
                    type: [],
                    industry: [{ slug: 'fintech', name: 'Fintech' }],
                    style: [],
                    color: [],
                },
            },
        });
        render(<PublicLayout>content</PublicLayout>);
        const field = document.getElementById(
            'site-search-bar',
        ) as HTMLInputElement;

        expect(field.value).toBe('stripe');

        fireEvent.change(field, { target: { value: ' linear ' } });
        fireEvent.submit(field.closest('form') as HTMLFormElement);

        expect(visit).toHaveBeenCalledWith(
            '/sites?industry=fintech&q=linear',
            {},
            { preserveState: true, preserveScroll: true },
        );
    });

    it('starts empty and drops filters on other pages', () => {
        at('/pages', { search: 'ignored' });
        render(<PublicLayout>content</PublicLayout>);
        const field = document.getElementById(
            'site-search-bar',
        ) as HTMLInputElement;

        expect(field.value).toBe('');

        fireEvent.change(field, { target: { value: 'stripe' } });
        fireEvent.submit(field.closest('form') as HTMLFormElement);

        expect(visit).toHaveBeenCalledWith(
            '/sites?q=stripe',
            {},
            { preserveState: true, preserveScroll: true },
        );
    });
});
