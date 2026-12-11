/**
 * Saved pages tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Mocks & fixtures - router spies, one collection, one section item
 * 2. Index            - cards, empty state, locked note
 * 3. Show             - items, remove, locked
 * ---------------------------------------------------------
 */

import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import SavedIndex from '@/pages/saved/index';
import SavedShow from '@/pages/saved/show';
import type { SavedItem } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Mocks & fixtures
// ──────────────────────────────────────────────
const router = vi.hoisted(() => ({ post: vi.fn(), delete: vi.fn() }));

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    router,
    Head: () => null,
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

const item: SavedItem = {
    key: 'section:40',
    kind: 'section',
    id: 40,
    title: 'Simple pricing',
    type: 'Pricing',
    page_title: 'Stripe pricing page',
    website: {
        name: 'Stripe',
        domain: 'stripe.com',
        url: '/sites/stripe',
        icon: null,
    },
    url: '/sites/stripe/pricing#pricing',
    image: null,
};

beforeEach(() => router.delete.mockClear());

// ──────────────────────────────────────────────
// 2. Index
// ──────────────────────────────────────────────
describe('Saved index', () => {
    it('links each collection with its count', () => {
        render(
            <SavedIndex
                locked={false}
                collections={[
                    {
                        id: 3,
                        name: 'Heroes',
                        items_count: 1,
                        updated_at: null,
                        cover: null,
                    },
                ]}
            />,
        );

        expect(
            screen.getByRole('link', { name: /Heroes/ }).getAttribute('href'),
        ).toBe('/saved/3');
        expect(screen.getByText('1 item')).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Create' })).toBeTruthy();
    });

    it('shows the empty state with a way to browse', () => {
        render(<SavedIndex locked={false} collections={[]} />);

        expect(screen.getByText('Nothing saved yet')).toBeTruthy();
        expect(screen.getByRole('link', { name: 'Browse pages' })).toBeTruthy();
    });

    it('keeps collections listed but locked once Pro ends', () => {
        render(
            <SavedIndex
                locked
                collections={[
                    {
                        id: 3,
                        name: 'Heroes',
                        items_count: 2,
                        updated_at: null,
                        cover: null,
                    },
                ]}
            />,
        );

        expect(screen.getByText('Your collections are kept')).toBeTruthy();
        expect(screen.getByRole('link', { name: 'Get Pro' })).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Create' })).toBeNull();
    });
});

// ──────────────────────────────────────────────
// 3. Show
// ──────────────────────────────────────────────
describe('Saved collection', () => {
    const collection = { id: 3, name: 'Heroes', items_count: 1 };

    it('lists items and removes one', () => {
        render(
            <SavedShow locked={false} collection={collection} items={[item]} />,
        );

        expect(
            screen
                .getByRole('link', { name: /Simple pricing/ })
                .getAttribute('href'),
        ).toBe('/sites/stripe/pricing#pricing');
        expect(
            screen.getByText('Stripe · Pricing on Stripe pricing page'),
        ).toBeTruthy();

        fireEvent.click(
            screen.getByRole('button', {
                name: 'Remove Simple pricing from this collection',
            }),
        );
        expect(router.delete).toHaveBeenCalledWith(
            '/saved/3/items',
            expect.objectContaining({ data: { type: 'section', id: 40 } }),
        );
    });

    it('hides rename and delete when locked', () => {
        render(<SavedShow locked collection={collection} items={[]} />);

        expect(screen.getByText('Your collections are kept')).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Rename' })).toBeNull();
        expect(screen.queryByRole('button', { name: 'Delete' })).toBeNull();
    });
});
