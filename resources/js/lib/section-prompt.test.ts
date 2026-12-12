/**
 * section-prompt tests
 *
 * The fixture is the Cal.com home hero as the fixed station reads it
 * (2026-12-12), trimmed to the parts the prompt uses.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures       - a Pro payload and an old one with no layout data
 * 2. The request    - opens with what to do, names the paste step
 * 3. Content/style  - words by role, chips, buttons, tokens
 * 4. Layout         - indented outline, capped length
 * 5. Old captures   - no structured_data still gives a useful prompt
 * 6. Credit line    - the prompt ends with a link back to UI Garage
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import {
    buildSectionPrompt,
    LAYOUT_LINE_LIMIT,
    layoutLines,
} from '@/lib/section-prompt';
import type { LayoutNode } from '@/lib/section-prompt';
import type { CopyPayload } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Fixtures
// ──────────────────────────────────────────────
const tree: LayoutNode = {
    type: 'box',
    tag: 'section',
    box: { w: 1320, h: 730 },
    padding: [168, 14, 96, 14],
    children: [
        {
            type: 'heading',
            level: 1,
            text: 'Where people find the time to meet',
            box: { w: 980, h: 173 },
            style: { size: 80, weight: 700, color: '#242424', align: 'center' },
            inline: [{ media: 'photo' }, { text: 'Intro call Booked' }],
        },
        {
            type: 'box',
            tag: 'div',
            box: { w: 640, h: 64 },
            layout: { display: 'flex', direction: 'row', gap: '16' },
            children: [
                {
                    type: 'button',
                    text: 'Sign up with Google',
                    box: { w: 312, h: 64 },
                    style: {
                        size: 20,
                        weight: 500,
                        color: '#ffffff',
                        background: '#242424',
                        radius: 14,
                    },
                },
            ],
        },
        {
            type: 'icon-link',
            label: 'Continue with Claude',
            box: { w: 36, h: 36 },
        },
    ],
};

const pro: CopyPayload = {
    uigarage: 'section',
    version: 1,
    website: {
        name: 'Cal.com',
        domain: 'cal.com',
        industry: 'Forms and scheduling',
        styles: [],
    },
    page: { title: 'Cal.com Home', type: 'Home', url: 'https://cal.com/' },
    section: {
        type: 'Hero',
        title: null,
        description: null,
        position: 1,
        layout_notes: null,
        palette: [],
        styles: [],
        keywords: [],
        structured_data: {
            copy: {
                badge: { text: 'NEW #1 Agentic scheduling platform' },
                headline: 'Where people find the time to meet',
                headlineInline: [
                    { media: 'photo', after: 'Where' },
                    { text: 'Intro call Booked', after: 'people' },
                ],
                subhead: 'Making time for millions of people every month.',
                body: [],
                ctas: [
                    { text: 'Sign up with Google', filled: true },
                    { text: 'Sign up with Microsoft', filled: false },
                ],
                iconLinks: [{ label: 'Continue with Claude' }],
            },
            layout: { size: { width: 1320, height: 730 }, tree },
            tokens: {
                fonts: [{ value: 'calSans', uses: 10 }],
                sizes: [
                    { value: 16, uses: 4 },
                    { value: 80, uses: 1 },
                ],
                textColors: [{ value: '#242424', uses: 7 }],
                radii: [{ value: 14, uses: 2 }],
            },
            background: { color: '#ffffff', image: null },
        },
    },
    source: 'https://uigarage.test/sites/calcom/home#hero',
    image: { device: 'desktop', width: 1440, height: 604 },
};

const old: CopyPayload = {
    ...pro,
    section: {
        ...pro.section,
        title: 'Simple pricing',
        description: 'Three plans side by side.',
        palette: ['#0B1F3A', '#FFFFFF'],
        structured_data: null,
    },
};

// ──────────────────────────────────────────────
// 2. The request
// ──────────────────────────────────────────────
describe('buildSectionPrompt', () => {
    const prompt = buildSectionPrompt(pro, 'https://uigarage.test/hero.avif');

    it('opens with the request, before any data', () => {
        expect(prompt.split('\n')[0]).toBe(
            "Rebuild this hero section from Cal.com's home page as a responsive component.",
        );
        expect(prompt).toContain("I'll paste a screenshot of it next.");
    });

    it('is plain text, not JSON', () => {
        expect(prompt.trim().startsWith('{')).toBe(false);
        expect(prompt).not.toContain('"uigarage"');
    });

    // ──────────────────────────────────────────────
    // 3. Content and style
    // ──────────────────────────────────────────────
    it('lists the words by role, with the headline chips apart', () => {
        expect(prompt).toContain(
            '- Badge: "NEW #1 Agentic scheduling platform"',
        );
        expect(prompt).toContain(
            '- Headline: "Where people find the time to meet"',
        );
        expect(prompt).toContain('  - Inline after "Where": a small photo');
        expect(prompt).toContain(
            '- Buttons: "Sign up with Google" (filled), "Sign up with Microsoft" (outlined)',
        );
        expect(prompt).toContain('- Icon links: Continue with Claude');
    });

    it('gives the style values, biggest text size first', () => {
        expect(prompt).toContain('- Section background: #ffffff');
        expect(prompt).toContain('- Font: calSans');
        expect(prompt).toContain('- Text sizes: 80, 16');
        expect(prompt).toContain('- Corner radius: 14');
    });

    it('links the page, UI Garage and the screenshot', () => {
        expect(prompt).toContain('- Live page: https://cal.com/');
        expect(prompt).toContain(
            '- Screenshot: https://uigarage.test/hero.avif',
        );
    });
});

// ──────────────────────────────────────────────
// 4. Layout
// ──────────────────────────────────────────────
describe('layoutLines', () => {
    it('indents children under their container', () => {
        expect(layoutLines(tree)).toEqual([
            '- section 1320x730, padding 168 14 96 14',
            '  - h1 "Where people find the time to meet" 80/700 #242424 center, with a small photo and a small card with "Intro call Booked" inline',
            '  - div 640x64, row, gap 16',
            '    - button "Sign up with Google" 20/500 #ffffff on #242424, radius 14, 312x64',
            '  - icon link "Continue with Claude", 36x36',
        ]);
    });

    it('stops at the line limit on busy sections', () => {
        const busy: LayoutNode = {
            type: 'box',
            tag: 'section',
            children: Array.from({ length: 200 }, (_, index) => ({
                type: 'text',
                text: `Item ${index}`,
            })),
        };

        const lines = layoutLines(busy);
        expect(lines).toHaveLength(LAYOUT_LINE_LIMIT + 1);
        expect(lines.at(-1)).toBe('- (more inside, see the screenshot)');
    });
});

// ──────────────────────────────────────────────
// 5. Old captures
// ──────────────────────────────────────────────
describe('a section with no layout data', () => {
    it('still asks clearly and uses the fields it has', () => {
        const prompt = buildSectionPrompt(old);

        expect(prompt).toContain('- Headline: "Simple pricing"');
        expect(prompt).toContain('- What it shows: Three plans side by side.');
        expect(prompt).toContain('- Colours: #0B1F3A, #FFFFFF');
        expect(prompt).not.toContain('## Layout');
    });
});

// ──────────────────────────────────────────────
// 6. Credit line (spec 011, FR-003)
// ──────────────────────────────────────────────
describe('the source line', () => {
    it('ends every prompt with a full link back to UI Garage', () => {
        const prompt = buildSectionPrompt(old).trimEnd();
        const last = prompt.split('\n').at(-1) ?? '';

        expect(last.startsWith('Source: UI Garage, http')).toBe(true);
        expect(last).toContain(old.source);
    });
});
