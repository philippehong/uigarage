/**
 * time-limit
 *
 * Gives one page a time budget. A Playwright call with no timeout of its
 * own (an evaluate on a page whose scripts never settle) can wait for
 * ever. Without a budget one stuck page held a whole website: loom.com
 * stopped on its 13th page for over an hour, and when the run's 110 minute
 * limit ran out, the 12 finished pages were reported failed with it.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. TimeLimitError  - thrown when the budget runs out
 * 2. withTimeLimit() - the promise's result, or TimeLimitError after ms
 * ---------------------------------------------------------
 *
 * Used by: station/capture.mjs (one budget per page)
 * Tests: station/lib/time-limit.test.mjs
 */

// ──────────────────────────────────────────────
// 1. TimeLimitError
// ──────────────────────────────────────────────
export class TimeLimitError extends Error {
    constructor(ms) {
        super(`Still not done after ${Math.round(ms / 1000)} seconds.`);
        this.name = 'TimeLimitError';
    }
}

// ──────────────────────────────────────────────
// 2. withTimeLimit()
// ──────────────────────────────────────────────
// The work itself is not stopped here: the caller closes the browser, and
// the stuck promise then fails. Its late failure is swallowed so it can
// never crash the run.
// Example: await withTimeLimit(capturePage(...), 360000)
export async function withTimeLimit(promise, ms) {
    let timer;
    const expired = new Promise((_, reject) => {
        timer = setTimeout(() => reject(new TimeLimitError(ms)), ms);
    });
    promise.catch(() => {});

    try {
        return await Promise.race([promise, expired]);
    } finally {
        clearTimeout(timer);
    }
}
