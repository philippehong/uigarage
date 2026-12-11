/**
 * PageCardGrid and SkeletonGrid tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. PageCardGrid - three columns at most, never four
 * 2. SkeletonGrid - nine placeholders fill three full rows
 * ---------------------------------------------------------
 */

import { render } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { PageCardGrid, SkeletonGrid } from '@/components/public/page-card';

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
