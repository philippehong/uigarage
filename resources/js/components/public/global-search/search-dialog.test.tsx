/**
 * SearchDialog tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures       - fetch and router mocks, sample answers
 * 2. Browse view    - shown with nothing typed, picks add pills
 * 3. Typing         - grouped list, keyboard, Backspace
 * 4. Device         - toggle, cleared on second press
 * 5. Show results   - visits /pages with every filter
 * 6. Errors         - retry button
 * ---------------------------------------------------------
 */

import { act, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import SearchDialog from './search-dialog';
import type { SearchToken } from './search-api';

// ──────────────────────────────────────────────
// 1. Fixtures
// ──────────────────────────────────────────────
const { visit } = vi.hoisted(() => ({ visit: vi.fn() }));

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    router: { visit, on: () => () => undefined },
}));

const browse = {
    groups: [],
    browse: {
        websites: [{ slug: 'stripe', name: 'Stripe', icon: null, count: 8 }],
        industries: [{ slug: 'fintech', name: 'Fintech', count: 12 }],
        pills: [
            {
                key: 'color',
                title: 'Colors',
                items: [
                    { slug: 'blue', name: 'Blue', count: 4, swatch: 'sw-blue' },
                ],
            },
        ],
    },
};

const typed = {
    browse: null,
    groups: [
        {
            key: 'text',
            title: 'Words in screenshots',
            items: [
                {
                    type: 'text',
                    value: 'pri',
                    label: 'pri',
                    sub: null,
                    count: 9,
                    swatch: null,
                },
            ],
        },
        {
            key: 'type',
            title: 'Page types',
            items: [
                {
                    type: 'type',
                    value: 'pricing',
                    label: 'Pricing',
                    sub: null,
                    count: 5,
                    swatch: null,
                },
            ],
        },
    ],
};

let preview: { total: number; items: unknown[] } = { total: 42, items: [] };
let failSuggest = false;
const fetchMock = vi.fn(async (url: string) => {
    if (url.startsWith('/search/preview')) {
        return { ok: true, json: async () => preview };
    }

    if (failSuggest) {
        return { ok: false, status: 500, json: async () => ({}) };
    }

    return {
        ok: true,
        json: async () => (url.includes('term=') ? typed : browse),
    };
});

beforeEach(() => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    vi.stubGlobal('fetch', fetchMock);
    fetchMock.mockClear();
    visit.mockReset();
    failSuggest = false;
    preview = { total: 42, items: [] };
});

afterEach(() => vi.useRealTimers());

function open(
    props: { tokens?: SearchToken[]; onDeviceChange?: () => void } = {},
) {
    const onOpenChange = vi.fn();
    render(
        <SearchDialog
            open
            onOpenChange={onOpenChange}
            initialTokens={props.tokens ?? []}
            device={null}
            onDeviceChange={props.onDeviceChange ?? vi.fn()}
        />,
    );

    return {
        onOpenChange,
        input: screen.getByRole('combobox') as HTMLInputElement,
    };
}

async function settle() {
    await act(async () => {
        await vi.advanceTimersByTimeAsync(400);
    });
}

// ──────────────────────────────────────────────
// 2. Browse view
// ──────────────────────────────────────────────
describe('browse view', () => {
    it('shows websites, industries and pill groups before typing', async () => {
        open();
        await settle();

        expect(screen.getByLabelText('Stripe, 8 pages')).toBeTruthy();
        expect(screen.getByText('Fintech')).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Blue' })).toBeTruthy();
        expect(
            screen.getByRole('button', { name: 'Show 42 pages' }),
        ).toBeTruthy();
    });

    it('turns a click into a pill with the type icon', async () => {
        open();
        await settle();

        fireEvent.click(screen.getByLabelText('Stripe, 8 pages'));

        const pill = document.querySelector('[data-token="site"]');
        expect(pill?.textContent).toContain('Stripe');
        expect(pill?.querySelector('[data-icon="site"]')).not.toBeNull();
    });

    it('shows a swatch instead of the drop icon for a color', async () => {
        open();
        await settle();

        fireEvent.click(screen.getByRole('button', { name: 'Blue' }));

        const pill = document.querySelector('[data-token="color"]');
        expect(pill?.querySelector('[data-swatch="sw-blue"]')).not.toBeNull();
    });
});

// ──────────────────────────────────────────────
// 3. Typing
// ──────────────────────────────────────────────
describe('typing', () => {
    it('lists grouped suggestions and moves with the arrow keys', async () => {
        const { input } = open();
        fireEvent.change(input, { target: { value: 'pri' } });
        await settle();

        const options = screen.getAllByRole('option');
        expect(options).toHaveLength(2);
        expect(options[0].getAttribute('aria-selected')).toBe('true');

        fireEvent.keyDown(input, { key: 'ArrowDown' });
        expect(
            screen.getAllByRole('option')[1].getAttribute('aria-selected'),
        ).toBe('true');

        fireEvent.keyDown(input, { key: 'Enter' });
        expect(
            document.querySelector('[data-token="type"]')?.textContent,
        ).toContain('Pricing');
        expect(input.value).toBe('');
    });

    it('quotes the words a page matched in the preview', async () => {
        preview = {
            total: 1,
            items: [
                {
                    id: 7,
                    url: '/sites/stripe/pricing#plans',
                    path: '/pricing',
                    title: 'Stripe pricing page',
                    type: null,
                    website: {
                        name: 'Stripe',
                        domain: 'stripe.com',
                        url: '/sites/stripe',
                        icon: null,
                    },
                    industry: null,
                    image: null,
                    alt: 'Stripe page',
                    match: {
                        section: 'plans',
                        snippet: 'Usage based billing for teams',
                    },
                },
            ],
        };
        const { input } = open();
        fireEvent.change(input, { target: { value: 'billing' } });
        await settle();

        expect(screen.getByText('Usage based billing for teams')).toBeTruthy();
    });

    it('asks the server for one type when a rail entry is picked', async () => {
        open();
        await settle();

        fireEvent.click(screen.getAllByRole('button', { name: /Styles/ })[0]);
        await settle();

        expect(
            fetchMock.mock.calls.some(([url]) =>
                String(url).includes('scope=style'),
            ),
        ).toBe(true);
    });

    it('removes the last pill with Backspace in an empty field', async () => {
        const { input } = open({
            tokens: [
                { type: 'site', value: 'stripe', label: 'Stripe' },
                { type: 'style', value: 'minimal', label: 'Minimal' },
            ],
        });
        await settle();

        fireEvent.keyDown(input, { key: 'Backspace' });

        expect(document.querySelector('[data-token="style"]')).toBeNull();
        expect(document.querySelector('[data-token="site"]')).not.toBeNull();
    });
});

// ──────────────────────────────────────────────
// 4. Device
// ──────────────────────────────────────────────
describe('device switch', () => {
    it('reports the picked device', async () => {
        const onDeviceChange = vi.fn();
        open({ onDeviceChange });

        fireEvent.click(screen.getByRole('button', { name: 'Mobile' }));

        expect(onDeviceChange).toHaveBeenCalledWith('mobile');
    });
});

// ──────────────────────────────────────────────
// 5. Show results
// ──────────────────────────────────────────────
describe('show results', () => {
    it('visits /pages with the pills and the word still in the field', async () => {
        const { input, onOpenChange } = open({
            tokens: [{ type: 'site', value: 'stripe', label: 'Stripe' }],
        });
        await settle();
        fireEvent.change(input, { target: { value: 'trial' } });

        fireEvent.click(screen.getByRole('button', { name: /^Show/ }));

        expect(onOpenChange).toHaveBeenCalledWith(false);
        expect(visit).toHaveBeenCalledWith('/pages?site=stripe&q=trial');
    });
});

// ──────────────────────────────────────────────
// 6. Errors
// ──────────────────────────────────────────────
describe('errors', () => {
    it('offers a retry when suggestions fail', async () => {
        failSuggest = true;
        open();
        await settle();

        expect(screen.getByText(/Search did not load/)).toBeTruthy();

        failSuggest = false;
        fireEvent.click(screen.getByRole('button', { name: 'Try again' }));
        await settle();

        expect(screen.getByLabelText('Stripe, 8 pages')).toBeTruthy();
    });
});
