/**
 * find-blocks.test.mjs
 *
 * findBlocks() needs real layout, so it runs in Chromium. Skipped where
 * Playwright's Chromium is not installed.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Helpers      - a page of four sections inside one wrapper
 * 2. findBlocks() - plain wrapper, display: contents wrapper
 * ---------------------------------------------------------
 */

import { existsSync } from 'node:fs';
import { chromium } from 'playwright';
import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { findBlocks } from './measure.mjs';

// ──────────────────────────────────────────────
// 1. Helpers
// ──────────────────────────────────────────────
// Notion's shape: body > div > div(display: contents) > header, main
// (two sections), footer.
const page = (wrapperStyle) => `<!doctype html><html><body style="margin:0">
<div><div style="${wrapperStyle}">
  <header style="height:80px"><h2>Nav</h2></header>
  <main>
    <section style="height:900px"><h2>Hero</h2></section>
    <section style="height:900px"><h2>Features</h2></section>
  </main>
  <footer style="height:300px"><h2>Footer</h2></footer>
</div></div></body></html>`;

const hasChromium = existsSync(chromium.executablePath());

// ──────────────────────────────────────────────
// 2. findBlocks()
// ──────────────────────────────────────────────
describe.skipIf(!hasChromium)('findBlocks in Chromium', () => {
    let browser;
    beforeAll(async () => {
        browser = await chromium.launch();
    });
    afterAll(async () => {
        await browser?.close();
    });

    const headingsOf = async (html) => {
        const tab = await browser.newPage({
            viewport: { width: 1440, height: 900 },
        });
        await tab.setContent(html);
        const blocks = await tab.evaluate(findBlocks);
        await tab.close();
        return blocks.map((block) => block.headings[0]);
    };

    it('splits a page inside a plain wrapper', async () => {
        expect(await headingsOf(page(''))).toEqual([
            'Nav',
            'Hero',
            'Features',
            'Footer',
        ]);
    });

    it('looks through a display: contents wrapper, as on notion.com', async () => {
        expect(await headingsOf(page('display: contents'))).toEqual([
            'Nav',
            'Hero',
            'Features',
            'Footer',
        ]);
    });
});
