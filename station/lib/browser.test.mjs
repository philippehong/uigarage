// @vitest-environment node
/**
 * browser.test.mjs
 *
 * Tests which browser the station starts.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. launchBrowser() - Chrome first, Playwright Chromium as fallback
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import { launchBrowser } from './browser.mjs';

// ──────────────────────────────────────────────
// 1. launchBrowser()
// ──────────────────────────────────────────────
// A fake Playwright browser type that records each launch's options and
// refuses the Chrome channel when `hasChrome` is false.
const fakeChromium = (hasChrome) => {
    const calls = [];
    return {
        calls,
        async launch(options = {}) {
            calls.push(options);
            if (options.channel === 'chrome' && !hasChrome) {
                throw new Error('Chromium distribution chrome is not found');
            }
            return { name: options.channel ?? 'bundled' };
        },
    };
};

describe('launchBrowser', () => {
    it('uses Google Chrome when it is installed', async () => {
        // Arrange
        const chromium = fakeChromium(true);

        // Act
        const { browser, channel } = await launchBrowser(chromium);

        // Assert
        expect(channel).toBe('chrome');
        expect(browser.name).toBe('chrome');
        expect(chromium.calls).toEqual([{ channel: 'chrome' }]);
    });

    it('falls back to Playwright Chromium and says why', async () => {
        // Arrange
        const chromium = fakeChromium(false);
        const lines = [];

        // Act
        const { browser, channel } = await launchBrowser(chromium, (line) =>
            lines.push(line),
        );

        // Assert
        expect(channel).toBe('chromium');
        expect(browser.name).toBe('bundled');
        expect(lines).toHaveLength(1);
        expect(lines[0]).toContain('H.264 videos will be blank');
    });
});
