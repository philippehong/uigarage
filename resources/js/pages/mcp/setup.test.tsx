/**
 * MCP setup page tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Mocks & fixtures - router spy, one connected app
 * 2. Pro and locked   - the Start Pro note shows only when not Pro
 * 3. App tabs         - each tab shows its own steps
 * 4. Connections      - empty state, Disconnect calls the route
 * ---------------------------------------------------------
 */

import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import McpSetup from '@/pages/mcp/setup';

// ──────────────────────────────────────────────
// 1. Mocks & fixtures
// ──────────────────────────────────────────────
const router = vi.hoisted(() => ({ delete: vi.fn() }));

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    router,
    Head: () => null,
    usePage: () => ({ props: { active_flags: ['pro-billing', 'mcp'] } }),
    Link: ({ href, children }: { href: string; children: unknown }) => (
        <a href={href}>{children as never}</a>
    ),
}));

const connection = {
    client_id: '9f1c-claude',
    name: 'Claude',
    connected_at: '2026-12-11T10:00:00+00:00',
};

beforeEach(() => router.delete.mockClear());

// ──────────────────────────────────────────────
// 2. Pro and locked
// ──────────────────────────────────────────────
describe('McpSetup', () => {
    it('shows the server address and no lock for Pro', () => {
        render(
            <McpSetup
                server_url="https://uigarage.net/mcp"
                is_pro
                connections={[]}
            />,
        );

        expect(
            screen.getAllByText('https://uigarage.net/mcp').length,
        ).toBeGreaterThan(0);
        expect(screen.queryByText('MCP comes with Pro')).toBeNull();
        expect(
            screen
                .getByRole('link', { name: 'Download skill' })
                .getAttribute('href'),
        ).toBe('/mcp-setup/skill');
    });

    it('asks a free member to start Pro', () => {
        render(
            <McpSetup
                server_url="https://uigarage.net/mcp"
                is_pro={false}
                connections={[]}
            />,
        );

        expect(screen.getByText('MCP comes with Pro')).toBeTruthy();
        expect(
            screen
                .getByRole('link', { name: 'Start Pro' })
                .getAttribute('href'),
        ).toBe('/pricing');
        // The skill is Pro only, like the tools.
        expect(
            screen.queryByRole('link', { name: 'Download skill' }),
        ).toBeNull();
        expect(screen.getByText('Comes with Pro')).toBeTruthy();
    });

    // ──────────────────────────────────────────────
    // 3. App tabs
    // ──────────────────────────────────────────────
    it('switches the steps when another app is picked', () => {
        render(
            <McpSetup
                server_url="https://uigarage.net/mcp"
                is_pro
                connections={[]}
            />,
        );

        expect(screen.getByText(/open Settings, then Connectors/)).toBeTruthy();

        fireEvent.click(screen.getByRole('tab', { name: 'Cursor' }));

        expect(screen.queryByText(/open Settings, then Connectors/)).toBeNull();
        expect(
            screen
                .getByRole('tab', { name: 'Cursor' })
                .getAttribute('aria-selected'),
        ).toBe('true');
    });

    // ──────────────────────────────────────────────
    // 4. Connections
    // ──────────────────────────────────────────────
    it('says when no app is connected', () => {
        render(
            <McpSetup
                server_url="https://uigarage.net/mcp"
                is_pro
                connections={[]}
            />,
        );

        expect(screen.getByText(/No apps connected yet/)).toBeTruthy();
    });

    it('disconnects one app', () => {
        render(
            <McpSetup
                server_url="https://uigarage.net/mcp"
                is_pro
                connections={[connection]}
            />,
        );

        fireEvent.click(
            screen.getByRole('button', { name: 'Disconnect Claude' }),
        );

        expect(router.delete).toHaveBeenCalledWith(
            '/mcp-setup/connections/9f1c-claude',
            expect.objectContaining({ preserveScroll: true }),
        );
    });
});
