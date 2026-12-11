/**
 * AccountLayout tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Mocks           - flags and the current address
 * 2. Menu            - base items, flagged items, current page
 * ---------------------------------------------------------
 */

import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import AccountLayout, { AccountCard } from '@/layouts/account-layout';

// ──────────────────────────────────────────────
// 1. Mocks
// ──────────────────────────────────────────────
const flags = vi.hoisted(() => ({ list: [] as string[] }));

vi.mock('@/lib/feature-flags', () => ({
    useFlag: (name: string) => flags.list.includes(name),
}));

vi.mock('@/hooks/use-current-url', () => ({
    useCurrentUrl: () => ({
        isCurrentOrParentUrl: (href: string) => href === '/settings/security',
    }),
}));

vi.mock('@inertiajs/react', () => ({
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

// ──────────────────────────────────────────────
// 2. Menu
// ──────────────────────────────────────────────
describe('AccountLayout', () => {
    it('shows the base items and marks the current page', () => {
        flags.list = [];
        render(
            <AccountLayout>
                <AccountCard title="Password" />
            </AccountLayout>,
        );

        const menu = screen.getByRole('navigation', { name: 'Account' });
        expect(menu.textContent).toContain('Profile');
        expect(menu.textContent).not.toContain('Billing');
        expect(
            screen
                .getByRole('link', { name: 'Security' })
                .getAttribute('aria-current'),
        ).toBe('page');
        expect(
            screen.getByRole('heading', { level: 1, name: 'Account' }),
        ).toBeTruthy();
        expect(screen.getByRole('heading', { name: 'Password' })).toBeTruthy();
    });

    it('adds Billing, MCP connections and Saved when they are on', () => {
        flags.list = ['pro-billing', 'mcp', 'saves'];
        render(<AccountLayout />);

        expect(
            screen.getByRole('link', { name: 'Billing' }).getAttribute('href'),
        ).toBe('/settings/billing');
        expect(
            screen
                .getByRole('link', { name: 'MCP connections' })
                .getAttribute('href'),
        ).toBe('/mcp-setup');
        expect(
            screen.getByRole('link', { name: 'Saved' }).getAttribute('href'),
        ).toBe('/saved');
    });
});
