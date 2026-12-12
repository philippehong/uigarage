/**
 * FilterSheet tests
 *
 * The phone filter sheet (Drill-in): category list with picks, sliding
 * into one category's values, search in long lists, colour swatches,
 * Clear all, and the footer button with the result count.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures       - categories as FilterBar builds them
 * 2. Trigger        - pill with the picked count
 * 3. Category list  - picks summarised, empty categories hidden
 * 4. Values         - drill in, links, back, search, swatches
 * 5. Footer         - result count closes the sheet
 * 6. pickedSummary  - helper
 * ---------------------------------------------------------
 */

import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import FilterSheet, { pickedSummary } from '@/components/public/filter-sheet';
import type {
    SheetCategory,
    SheetItem,
} from '@/components/public/filter-sheet';

// ──────────────────────────────────────────────
// 1. Fixtures
// ──────────────────────────────────────────────
function item(
    name: string,
    picked = false,
    swatch: string | null = null,
): SheetItem {
    const slug = name.toLowerCase().replace(/\s+/g, '-');

    return {
        key: slug,
        label: name,
        text: name,
        href: `/pages?x=${slug}`,
        count: 3,
        picked,
        swatch,
    };
}

const industries = [
    'Developer tools',
    'Project management',
    'Analytics',
    'Email and newsletters',
    'AI models and labs',
    'AI coding',
    'AI search',
    'Payments',
    'Banking',
];

const categories: SheetCategory[] = [
    {
        name: 'type',
        label: 'Page type',
        picked: [],
        groups: [{ name: null, items: [item('Home'), item('Pricing')] }],
    },
    {
        name: 'industry',
        label: 'Industry',
        picked: [{ name: 'Developer tools' }],
        groups: [
            {
                name: 'SaaS',
                items: industries
                    .slice(0, 4)
                    .map((name, index) => item(name, index === 0)),
            },
            {
                name: 'AI',
                items: industries.slice(4, 7).map((name) => item(name)),
            },
            {
                name: 'Finance',
                items: industries.slice(7).map((name) => item(name)),
            },
        ],
    },
    {
        name: 'style',
        label: 'Style',
        picked: [],
        groups: [{ name: null, items: [] }],
    },
    {
        name: 'color',
        label: 'Color',
        picked: [{ name: 'Blue' }],
        swatches: true,
        groups: [
            {
                name: null,
                items: [
                    item('Blue', true, 'sw-blue'),
                    item('Green', false, 'sw-green'),
                ],
            },
        ],
    },
];

function renderSheet(clearHref: string | null = '/pages') {
    render(
        <FilterSheet
            categories={categories}
            total={55}
            noun="page"
            clearHref={clearHref}
        />,
    );
}

// ──────────────────────────────────────────────
// 2. Trigger
// ──────────────────────────────────────────────
describe('FilterSheet trigger', () => {
    it('counts every picked value on the pill', () => {
        renderSheet();

        const trigger = screen.getByRole('button', { name: /Filters/ });
        expect(within(trigger).getByText('2')).toBeTruthy();
        expect(screen.queryByRole('dialog')).toBeNull();
    });
});

// ──────────────────────────────────────────────
// 3. Category list
// ──────────────────────────────────────────────
describe('FilterSheet category list', () => {
    it('shows each category with its picks and hides empty ones', async () => {
        renderSheet();
        await userEvent.click(screen.getByRole('button', { name: /Filters/ }));

        const dialog = screen.getByRole('dialog');
        expect(
            within(dialog).getByRole('button', {
                name: /Industry\s*Developer tools/,
            }),
        ).toBeTruthy();
        expect(
            within(dialog).getByRole('button', { name: /Page type\s*Any/ }),
        ).toBeTruthy();
        // Style has no values yet, so it is not offered.
        expect(
            within(dialog).queryByRole('button', { name: /^Style/ }),
        ).toBeNull();
        expect(
            within(dialog)
                .getByRole('link', { name: 'Clear all' })
                .getAttribute('href'),
        ).toBe('/pages');
    });

    it('leaves out Clear all when nothing is picked', async () => {
        renderSheet(null);
        await userEvent.click(screen.getByRole('button', { name: /Filters/ }));

        expect(screen.queryByRole('link', { name: 'Clear all' })).toBeNull();
    });
});

// ──────────────────────────────────────────────
// 4. Values
// ──────────────────────────────────────────────
describe('FilterSheet values', () => {
    it('drills into a category, lists its values as links, and goes back', async () => {
        renderSheet();
        await userEvent.click(screen.getByRole('button', { name: /Filters/ }));
        await userEvent.click(screen.getByRole('button', { name: /Industry/ }));

        const picked = screen.getByRole('checkbox', {
            name: /Developer tools/,
        });
        expect(picked.getAttribute('aria-checked')).toBe('true');
        expect(picked.getAttribute('href')).toBe('/pages?x=developer-tools');
        expect(screen.getByText('Finance')).toBeTruthy();

        await userEvent.click(
            screen.getByRole('button', { name: /Back to all filters/ }),
        );
        expect(
            screen.queryByRole('button', { name: /Back to all filters/ }),
        ).toBeNull();
    });

    it('searches long lists', async () => {
        renderSheet();
        await userEvent.click(screen.getByRole('button', { name: /Filters/ }));
        await userEvent.click(screen.getByRole('button', { name: /Industry/ }));
        await userEvent.type(
            screen.getByRole('searchbox', { name: 'Search industry' }),
            'ai',
        );

        expect(
            screen.getByRole('checkbox', { name: /AI coding/ }),
        ).toBeTruthy();
        expect(screen.queryByRole('checkbox', { name: /Payments/ })).toBeNull();

        await userEvent.clear(screen.getByRole('searchbox'));
        await userEvent.type(screen.getByRole('searchbox'), 'zzz');
        expect(screen.getByText('No match. Try another word.')).toBeTruthy();
    });

    it('has no search box for short lists', async () => {
        renderSheet();
        await userEvent.click(screen.getByRole('button', { name: /Filters/ }));
        await userEvent.click(
            screen.getByRole('button', { name: /Page type/ }),
        );

        expect(screen.queryByRole('searchbox')).toBeNull();
    });

    it('shows colours as swatches', async () => {
        renderSheet();
        await userEvent.click(screen.getByRole('button', { name: /Filters/ }));
        await userEvent.click(screen.getByRole('button', { name: /Color/ }));

        const blue = screen.getByRole('checkbox', { name: 'Blue, 3' });
        expect(blue.getAttribute('aria-checked')).toBe('true');
        expect(
            screen
                .getByRole('checkbox', { name: 'Green, 3' })
                .getAttribute('aria-checked'),
        ).toBe('false');
    });
});

// ──────────────────────────────────────────────
// 5. Footer
// ──────────────────────────────────────────────
describe('FilterSheet footer', () => {
    it('shows the result count and closes the sheet', async () => {
        renderSheet();
        await userEvent.click(screen.getByRole('button', { name: /Filters/ }));
        await userEvent.click(
            screen.getByRole('button', { name: 'Show 55 pages' }),
        );

        expect(screen.queryByRole('dialog')).toBeNull();
    });
});

// ──────────────────────────────────────────────
// 6. pickedSummary
// ──────────────────────────────────────────────
describe('pickedSummary', () => {
    it('joins picked names or says Any', () => {
        expect(pickedSummary([])).toBe('Any');
        expect(pickedSummary([{ name: 'Blue' }, { name: 'Green' }])).toBe(
            'Blue, Green',
        );
    });
});
