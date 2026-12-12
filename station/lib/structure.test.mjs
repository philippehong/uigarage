/**
 * structure.test.mjs
 *
 * extractSection() reads computed styles, so it runs in real Chromium.
 * The fixture copies the shapes that broke the Cal.com hero (2026-12-12):
 * a headline with a photo and a widget set between its words, an icon
 * link named only for screen readers, oklch colours and see-through
 * shadow layers. Skipped where Playwright's Chromium is not installed.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixture        - a hero like Cal.com's
 * 2. extractSection - headline words, chips, icon links, colours, shadows
 * ---------------------------------------------------------
 */

import { existsSync } from 'node:fs';
import { chromium } from 'playwright';
import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { extractSection } from './structure.mjs';

// ──────────────────────────────────────────────
// 1. Fixture
// ──────────────────────────────────────────────
const hero = `<!doctype html><html><body style="margin:0;font-family:sans-serif">
<section id="hero" style="padding:100px 20px;text-align:center;background:#fff">
  <h1 style="font-size:80px;color:#242424;margin:0">
    Where
    <span aria-hidden="true" style="display:inline-block;width:90px;height:52px;background:rgb(243,244,246)"><canvas width="90" height="52"></canvas></span>
    people
    <span aria-hidden="true" style="display:inline-block;background:#f3f4f6;font-size:16px">
      <span>Intro call</span>
      <span style="opacity:0">10:00 PM</span>
      <span>Booked</span>
    </span>
    find the time to meet
  </h1>
  <a href="/go" style="display:inline-block;padding:12px 16px;background:oklch(0.205 0 0);color:oklch(0.985 0 0);box-shadow:rgba(0,0,0,0) 0px 0px 0px 0px, rgba(0,0,0,0.1) 0px 2px 4px 0px">Get started</a>
  <ul style="display:flex;gap:12px;justify-content:center;list-style:none">
    <li><a href="https://claude.ai" style="display:inline-flex;width:36px;height:36px"><span aria-hidden="true" style="display:block;width:20px;height:20px;background:#242424"></span><span style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)">Continue with Claude</span></a></li>
    <li><a href="https://chatgpt.com" style="display:inline-flex;width:36px;height:36px"><span aria-hidden="true" style="display:block;width:20px;height:20px;background:#242424"></span><span style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)">Continue with ChatGPT</span></a></li>
  </ul>
</section></body></html>`;

const hasChromium = existsSync(chromium.executablePath());

const flatten = (node, out = []) => {
    if (!node) return out;
    out.push(node);
    (node.children ?? []).forEach((child) => flatten(child, out));
    return out;
};

// ──────────────────────────────────────────────
// 2. extractSection
// ──────────────────────────────────────────────
describe.skipIf(!hasChromium)('extractSection in Chromium', () => {
    let browser;
    let nodes;
    beforeAll(async () => {
        browser = await chromium.launch();
        const tab = await browser.newPage({
            viewport: { width: 1440, height: 900 },
        });
        await tab.setContent(hero);
        const result = await tab.evaluate(extractSection, {
            selectors: ['#hero'],
        });
        nodes = flatten(result.tree);
    });
    afterAll(async () => {
        await browser?.close();
    });

    it('keeps only the words in the headline and lists the chips apart', () => {
        const heading = nodes.find((node) => node.type === 'heading');
        expect(heading.text).toBe('Where people find the time to meet');
        expect(heading.inline).toHaveLength(2);
        expect(heading.inline[0].media).toBe('photo');
        expect(heading.inline[1].text).toBe('Intro call Booked');
        // Where each chip sits, so a rebuild can place it.
        expect(heading.inline.map((chip) => chip.after)).toEqual([
            'Where',
            'people',
        ]);
        expect(heading.runs ?? []).toEqual([]);
    });

    it('reads an icon-only link as an icon link with its name', () => {
        const icons = nodes.filter((node) => node.type === 'icon-link');
        expect(icons.map((icon) => icon.label)).toEqual([
            'Continue with Claude',
            'Continue with ChatGPT',
        ]);
        expect(icons[0].href).toBe('https://claude.ai');
        expect(nodes.some((node) => node.text === 'Continue with Claude')).toBe(
            false,
        );
    });

    it('turns oklch colours into hex', () => {
        const button = nodes.find((node) => node.type === 'button');
        expect(button.style.background).toMatch(/^#[0-9a-f]{6}$/);
        expect(button.style.color).toMatch(/^#[0-9a-f]{6}$/);
    });

    it('drops empty shadow layers and never cuts a colour in half', () => {
        const button = nodes.find((node) => node.type === 'button');
        expect(button.style.shadow).toBe('0px 2px 4px 0px #0000001a');
    });
});
