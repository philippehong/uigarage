// @vitest-environment node
/**
 * time-limit.test.mjs
 *
 * One page's time budget.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. withTimeLimit() - result in time, error when late, late failure ignored
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import { TimeLimitError, withTimeLimit } from './time-limit.mjs';

// ──────────────────────────────────────────────
// 1. withTimeLimit()
// ──────────────────────────────────────────────
describe('withTimeLimit', () => {
    const after = (ms, value, fail = false) =>
        new Promise((resolve, reject) =>
            setTimeout(
                () => (fail ? reject(new Error(value)) : resolve(value)),
                ms,
            ),
        );

    it('returns the result when the work finishes in time', async () => {
        await expect(withTimeLimit(after(5, 'page'), 200)).resolves.toBe(
            'page',
        );
    });

    it('passes on a normal failure', async () => {
        await expect(
            withTimeLimit(after(5, 'blank', true), 200),
        ).rejects.toThrow('blank');
    });

    it('gives up on a page that never finishes (loom.com/sdk)', async () => {
        // Arrange - work that never settles
        const stuck = new Promise(() => {});

        // Act + Assert
        await expect(withTimeLimit(stuck, 20)).rejects.toBeInstanceOf(
            TimeLimitError,
        );
    });

    it('ignores a failure that comes after the budget ran out', async () => {
        // Arrange - the browser is closed, so the stuck work fails later
        const late = after(40, 'Target closed', true);

        // Act
        await expect(withTimeLimit(late, 10)).rejects.toBeInstanceOf(
            TimeLimitError,
        );

        // Assert - no unhandled rejection once the late failure arrives
        await new Promise((resolve) => setTimeout(resolve, 60));
    });
});
