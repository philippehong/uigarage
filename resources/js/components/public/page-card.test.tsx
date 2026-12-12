/**
 * PageCardGrid and SkeletonGrid tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. PageCardGrid - three columns at most, never four
 * 2. SkeletonGrid - nine placeholders fill three full rows
 * 3. MatchQuote   - the searched words, as plain text
 * 4. markWords    - splits around the searched words, case blind
 * 5. matchReason  - why a card is in the list
 * ---------------------------------------------------------
 */

import { render } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import {
    MatchQuote,
    markWords,
    matchReason,
    PageCardGrid,
    SkeletonGrid,
} from '@/components/public/page-card';

// ──────────────────────────────────────────────
// 1. PageCardGrid
// ──────────────────────────────────────────────
describe('PageCardGrid', () => {
    it('shows three cards per row on wide screens, not four', () => {
        const { container } = render(
            <PageCardGrid>
                <div />
            </PageCardGrid>,
        );
        const grid = container.firstElementChild;

        expect(grid?.className).toContain('lg:grid-cols-3');
        expect(grid?.className).not.toContain('grid-cols-4');
    });
});

// ──────────────────────────────────────────────
// 2. SkeletonGrid
// ──────────────────────────────────────────────
describe('SkeletonGrid', () => {
    it('renders nine placeholders by default', () => {
        const { container } = render(<SkeletonGrid />);

        expect(container.querySelectorAll('[aria-hidden="true"]')).toHaveLength(
            9,
        );
    });
});

// ──────────────────────────────────────────────
// 3. MatchQuote
// ──────────────────────────────────────────────
describe('MatchQuote', () => {
    it('shows the snippet as text, never as markup', () => {
        const { container } = render(
            <MatchQuote snippet="Usage based <b>billing</b> for teams" />,
        );

        expect(container.textContent).toContain(
            'Usage based <b>billing</b> for teams',
        );
        expect(container.querySelector('b')).toBeNull();
    });
});

// ──────────────────────────────────────────────
// 4. markWords
// ──────────────────────────────────────────────
describe('markWords', () => {
    it('marks every searched word, whatever its case', () => {
        expect(markWords('Pricing and pricing plans', 'pricing')).toEqual([
            { text: 'Pricing', marked: true },
            { text: ' and ', marked: false },
            { text: 'pricing', marked: true },
            { text: ' plans', marked: false },
        ]);
    });

    it('treats the search as words, never as a pattern', () => {
        expect(markWords('a.b (c)', '.*')).toEqual([
            { text: 'a.b (c)', marked: false },
        ]);
    });

    it('leaves the snippet alone without a search', () => {
        expect(markWords('Plans', null)).toEqual([
            { text: 'Plans', marked: false },
        ]);
    });
});

// ──────────────────────────────────────────────
// 5. matchReason
// ──────────────────────────────────────────────
describe('matchReason', () => {
    const match = {
        section: 'plans',
        snippet: null,
        count: 3,
        reason: 'sections' as const,
    };

    it('counts the sections that say the words', () => {
        expect(matchReason(match, true)).toBe('Says it in 3 sections');
        expect(matchReason({ ...match, count: 1 }, true)).toBe(
            'Says it in 1 section',
        );
    });

    it('says "Matches" for filters without words', () => {
        expect(matchReason(match, false)).toBe('Matches 3 sections');
    });

    it('says when only the title has the words', () => {
        expect(
            matchReason(
                { section: null, snippet: null, count: 0, reason: 'title' },
                true,
            ),
        ).toBe('In the page title only');
    });
});
