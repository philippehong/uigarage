/**
 * Vitest setup
 *
 * Runs before every frontend test file.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Cleanup - unmount rendered components after each test
 * ---------------------------------------------------------
 */

import { cleanup } from '@testing-library/react';
import { afterEach } from 'vitest';

// ──────────────────────────────────────────────
// 1. Cleanup
// ──────────────────────────────────────────────
// Without globals, Testing Library cannot register its own cleanup, so
// each test would see the DOM left by the one before.
afterEach(() => {
    cleanup();
});
