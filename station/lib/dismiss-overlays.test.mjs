/**
 * dismiss-overlays.test.mjs
 *
 * dismissOverlays() in Chromium: it reads real styles and visible text,
 * which jsdom does not have. Skipped where Playwright's Chromium is not
 * installed.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Helpers           - a page with a sticky header and a banner
 * 2. dismissOverlays() - banner hidden, site header kept
 * ---------------------------------------------------------
 */

import { existsSync } from 'node:fs';
import { chromium } from 'playwright';
import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { dismissOverlays } from './measure.mjs';

// ──────────────────────────────────────────────
// 1. Helpers
// ──────────────────────────────────────────────
// Vercel's shape: a sticky <header> whose <script> mentions cookies.
const PAGE = `<!doctype html><html><body style="margin:0">
<header id="site" style="position:sticky;top:0;height:64px">
  <nav><a href="/">Home</a><a href="/pricing">Pricing</a></nav>
  <script>document.cookie = 'theme=dark'; /* consent mode */</script>
</header>
<main style="height:2000px"><h1>Hero</h1></main>
<div id="banner" style="position:fixed;bottom:0;left:0;right:0;height:120px">
  We use cookies. <button>Reject all</button> <button>Accept</button>
</div>
</body></html>`;

const hasChromium = existsSync(chromium.executablePath());

// ──────────────────────────────────────────────
// 2. dismissOverlays()
// ──────────────────────────────────────────────
describe.skipIf(!hasChromium)('dismissOverlays in Chromium', () => {
    let browser;
    beforeAll(async () => {
        browser = await chromium.launch();
    });
    afterAll(async () => {
        await browser?.close();
    });

    it('hides the cookie banner and keeps a header whose script mentions cookies', async () => {
        // Arrange
        const tab = await browser.newPage();
        await tab.setContent(PAGE);

        // Act
        const handled = await tab.evaluate(dismissOverlays);
        const shown = await tab.evaluate(() => ({
            header: getComputedStyle(document.getElementById('site')).display,
            banner: getComputedStyle(document.getElementById('banner')).display,
        }));
        await tab.close();

        // Assert
        expect(handled).toBe(1);
        expect(shown).toEqual({ header: 'block', banner: 'none' });
    });
});
