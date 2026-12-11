/**
 * SavePopover tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Mocks & fixtures - router spies, a Pro state with two collections
 * 2. Locked           - visitors and free members get the paywall
 * 3. Pro              - checks, add, remove, create with the item
 * ---------------------------------------------------------
 */

import { act, fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import SavePopover, { itemKey } from '@/components/public/save-popover';
import type { SavesState } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Mocks & fixtures
// ──────────────────────────────────────────────
const router = vi.hoisted(() => ({ post: vi.fn(), delete: vi.fn() }));

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    router,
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

const pro: SavesState = {
    can_save: true,
    collections: [
        { id: 1, name: 'Heroes', items_count: 3 },
        { id: 2, name: 'Pricing', items_count: 0 },
    ],
    saved: { 'page:7': [1] },
};

beforeEach(() => {
    router.post.mockClear();
    router.delete.mockClear();
});

// ──────────────────────────────────────────────
// 2. Locked
// ──────────────────────────────────────────────
describe('SavePopover locked', () => {
    it('shows the Pro paywall for people who cannot save', () => {
        render(
            <SavePopover
                saves={{ can_save: false, collections: [], saved: {} }}
                target={{ type: 'page', id: 7 }}
                label="Pricing page"
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: /Save.*\(Pro\)/ }));

        expect(screen.getByText('Saving is a Pro feature')).toBeTruthy();
        expect(
            screen.getByRole('link', { name: 'Get Pro' }).getAttribute('href'),
        ).toBe('/pricing');
    });
});

// ──────────────────────────────────────────────
// 3. Pro
// ──────────────────────────────────────────────
describe('SavePopover for Pro members', () => {
    it('builds the same item key as the server', () => {
        expect(itemKey({ type: 'section', id: 40 })).toBe('section:40');
    });

    it('reads Saved and checks the collections that hold the item', () => {
        render(
            <SavePopover
                saves={pro}
                target={{ type: 'page', id: 7 }}
                label="Pricing page"
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'Saved' }));

        expect(
            screen
                .getByRole('checkbox', { name: /Heroes/ })
                .getAttribute('aria-checked'),
        ).toBe('true');
        expect(
            screen
                .getByRole('checkbox', { name: /Pricing/ })
                .getAttribute('aria-checked'),
        ).toBe('false');
    });

    it('adds to an empty collection and removes from a checked one', () => {
        render(
            <SavePopover
                saves={pro}
                target={{ type: 'page', id: 7 }}
                label="Pricing page"
            />,
        );
        fireEvent.click(screen.getByRole('button', { name: 'Saved' }));

        fireEvent.click(screen.getByRole('checkbox', { name: /Pricing/ }));
        expect(router.post).toHaveBeenCalledWith(
            '/saved/2/items',
            { type: 'page', id: 7 },
            expect.objectContaining({ preserveScroll: true }),
        );
        // Rows stay disabled until the request finishes.
        expect(
            screen
                .getByRole('checkbox', { name: /Heroes/ })
                .hasAttribute('disabled'),
        ).toBe(true);
        act(() => {
            router.post.mock.calls[0][2].onFinish();
        });

        fireEvent.click(screen.getByRole('checkbox', { name: /Heroes/ }));
        expect(router.delete).toHaveBeenCalledWith(
            '/saved/1/items',
            expect.objectContaining({ data: { type: 'page', id: 7 } }),
        );
    });

    it('creates a collection with the item, and asks for a name first', () => {
        render(
            <SavePopover
                saves={pro}
                target={{ type: 'section', id: 40 }}
                label="Hero"
                compact
            />,
        );
        fireEvent.click(screen.getByRole('button', { name: 'Save Hero' }));

        fireEvent.click(
            screen.getByRole('button', { name: 'Create collection' }),
        );
        expect(screen.getByText('Give the collection a name.')).toBeTruthy();
        expect(router.post).not.toHaveBeenCalled();

        fireEvent.change(screen.getByLabelText('New collection name'), {
            target: { value: 'Hero ideas' },
        });
        fireEvent.click(
            screen.getByRole('button', { name: 'Create collection' }),
        );
        expect(router.post).toHaveBeenCalledWith(
            '/saved',
            { name: 'Hero ideas', item: { type: 'section', id: 40 } },
            expect.any(Object),
        );
    });
});
