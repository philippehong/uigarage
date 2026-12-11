// @vitest-environment node
/**
 * blocking.test.mjs
 *
 * Tests the parts of blocking.mjs that need no browser or download.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. chatFilterRules() - chat hosts become network filters
 * 2. chatHideCss()     - one rule that hides every chat container
 * 3. loadBlocker()     - fresh cache reused, stale or missing rebuilt
 * ---------------------------------------------------------
 */

import { mkdtemp, readFile, utimes, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { describe, expect, it, vi } from 'vitest';
import {
    CHAT_HIDE_SELECTORS,
    CHAT_SCRIPT_DOMAINS,
    chatFilterRules,
    chatHideCss,
    FILTER_LISTS,
    loadBlocker,
} from './blocking.mjs';

// ──────────────────────────────────────────────
// 1. chatFilterRules()
// ──────────────────────────────────────────────
describe('chatFilterRules', () => {
    it('writes one ||host^ rule per chat host', () => {
        const rules = chatFilterRules().split('\n');

        expect(rules).toHaveLength(CHAT_SCRIPT_DOMAINS.length);
        expect(rules).toContain('||widget.intercom.io^');
        expect(rules).toContain('||embed.tawk.to^');
    });

    it('uses only https filter lists', () => {
        expect(FILTER_LISTS.every((url) => url.startsWith('https://'))).toBe(
            true,
        );
    });
});

// ──────────────────────────────────────────────
// 2. chatHideCss()
// ──────────────────────────────────────────────
describe('chatHideCss', () => {
    it('hides every chat selector with one important rule', () => {
        const css = chatHideCss();

        for (const selector of CHAT_HIDE_SELECTORS) {
            expect(css).toContain(selector);
        }
        expect(css).toContain('display: none !important');
    });
});

// ──────────────────────────────────────────────
// 3. loadBlocker()
// ──────────────────────────────────────────────
// A fake engine stands in for Ghostery so nothing is downloaded.
const fakeEngine = (bytes) => ({ serialize: () => bytes });

describe('loadBlocker', () => {
    it('builds and caches an engine when there is no cache', async () => {
        // Arrange
        const dir = await mkdtemp(join(tmpdir(), 'uig-blocker-'));
        const build = vi.fn(async () => fakeEngine(new Uint8Array([1, 2, 3])));

        // Act
        await loadBlocker(dir, { build, restore: vi.fn() });

        // Assert
        expect(build).toHaveBeenCalledOnce();
        expect([...(await readFile(join(dir, 'ghostery-engine.bin')))]).toEqual(
            [1, 2, 3],
        );
    });

    it('reuses a cache younger than a day', async () => {
        const dir = await mkdtemp(join(tmpdir(), 'uig-blocker-'));
        await writeFile(join(dir, 'ghostery-engine.bin'), new Uint8Array([7]));
        const build = vi.fn();
        const restore = vi.fn(() => 'restored');

        const engine = await loadBlocker(dir, { build, restore });

        expect(engine).toBe('restored');
        expect(build).not.toHaveBeenCalled();
        expect([...restore.mock.calls[0][0]]).toEqual([7]);
    });

    it('rebuilds a cache older than a day', async () => {
        const dir = await mkdtemp(join(tmpdir(), 'uig-blocker-'));
        const file = join(dir, 'ghostery-engine.bin');
        await writeFile(file, new Uint8Array([7]));
        const twoDaysAgo = new Date(Date.now() - 2 * 24 * 60 * 60 * 1000);
        await utimes(file, twoDaysAgo, twoDaysAgo);
        const build = vi.fn(async () => fakeEngine(new Uint8Array([9])));
        const restore = vi.fn();

        await loadBlocker(dir, { build, restore });

        expect(build).toHaveBeenCalledOnce();
        expect(restore).not.toHaveBeenCalled();
    });
});
