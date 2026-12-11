/**
 * SiteSearch tests
 *
 * The name search on /sites. It used to live in the top bar, which now
 * opens the global search dialog (spec 005).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures - router mock
 * 2. Submit   - keeps picked filters, trims the word
 * ---------------------------------------------------------
 */

import { fireEvent, render } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import SiteSearch from '@/components/public/site-search';

// ──────────────────────────────────────────────
// 1. Fixtures
// ──────────────────────────────────────────────
const { visit } = vi.hoisted(() => ({ visit: vi.fn() }));

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    router: { get: visit, on: () => () => undefined },
}));

// ──────────────────────────────────────────────
// 2. Submit
// ──────────────────────────────────────────────
describe('SiteSearch', () => {
    it('shows the current search and keeps the picked filters', () => {
        render(
            <SiteSearch
                id="site-search-list"
                search="stripe"
                filters={{
                    type: [],
                    industry: [{ slug: 'fintech', name: 'Fintech' }],
                    style: [],
                    color: [],
                }}
            />,
        );
        const field = document.getElementById(
            'site-search-list',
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
});
