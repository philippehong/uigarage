// @vitest-environment node
/**
 * browser.test.mjs
 *
 * Tests which browser the station starts.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. launchBrowser() - Chrome first, Playwright Chromium as fallback
 * 2. densityArgs()    - the screen density flag for 2x captures
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import { densityArgs, launchBrowser } from './browser.mjs';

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
        expect(chromium.calls).toEqual([{ channel: 'chrome', args: [] }]);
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

    it('gives both browsers the density flag', async () => {
        // Arrange
        const chromium = fakeChromium(false);

        // Act
        await launchBrowser(chromium, () => {}, 2);

        // Assert
        const flag = ['--force-device-scale-factor=2'];
        expect(chromium.calls).toEqual([
            { channel: 'chrome', args: flag },
            { args: flag },
        ]);
    });
});

// ──────────────────────────────────────────────
// 2. densityArgs()
// ──────────────────────────────────────────────
describe('densityArgs', () => {
    it('sets the screen density for 2x captures', () => {
        expect(densityArgs(2)).toEqual(['--force-device-scale-factor=2']);
    });

    it('adds nothing at 1x', () => {
        expect(densityArgs(1)).toEqual([]);
    });
});
