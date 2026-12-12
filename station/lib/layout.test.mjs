// @vitest-environment node
/**
 * layout.test.mjs
 *
 * Tests the pure half of the structure reader on hand-made trees.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Helpers          - small tree builders
 * 2. tidyTree()       - stacked twins fold into one
 * 3. tallyTokens()    - grouped values with counts
 * 4. pickCopy()       - eyebrow, headline, subhead, body, CTAs
 * 5. structuredData() - null for missing or failed reads
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import {
    pickCopy,
    structuredData,
    tallyTokens,
    tidyTree,
    TOKEN_LIMIT,
} from './layout.mjs';

// ──────────────────────────────────────────────
// 1. Helpers
// ──────────────────────────────────────────────
const text = (value, y, extra = {}) => ({
    type: 'text',
    text: value,
    box: { x: 80, y, w: 600, h: 24 },
    style: { font: 'Inter', size: 16, weight: 400, color: '#425466' },
    ...extra,
});

const heading = (value, y, level, size) =>
    text(value, y, {
        type: 'heading',
        level,
        box: { x: 80, y, w: 700, h: size * 2 },
        style: { font: 'Sohne', size, weight: 600, color: '#0a2540' },
    });

const button = (value, background) => ({
    type: 'button',
    text: value,
    href: '/start',
    box: { x: 80, y: 400, w: 140, h: 44 },
    style: {
        font: 'Inter',
        size: 15,
        weight: 600,
        color: '#ffffff',
        background,
        radius: 999,
        padding: [12, 20, 12, 20],
    },
});

const root = (children) => ({
    type: 'box',
    tag: 'section',
    box: { x: 0, y: 0, w: 1440, h: 600 },
    background: '#f6f9fc',
    padding: [96, 0, 96, 0],
    layout: { display: 'grid', gap: '32' },
    children,
});

// ──────────────────────────────────────────────
// 2. tidyTree()
// ──────────────────────────────────────────────
describe('tidyTree', () => {
    it('folds a stacked copy of the same text into one node', () => {
        const front = heading('Grow faster', 100, 1, 64);
        const back = {
            ...heading('Grow faster', 101, 1, 64),
            style: { ...front.style, color: '#635bff' },
        };

        const tree = tidyTree(root([front, back]));

        expect(tree.children).toHaveLength(1);
        expect(tree.children[0].layers).toBe(2);
        expect(tree.children[0].layerColors).toEqual(['#0a2540', '#635bff']);
    });

    it('keeps the same text when it sits somewhere else', () => {
        const tree = tidyTree(
            root([text('Learn more', 100), text('Learn more', 300)]),
        );

        expect(tree.children).toHaveLength(2);
    });
});

// ──────────────────────────────────────────────
// 3. tallyTokens()
// ──────────────────────────────────────────────
describe('tallyTokens', () => {
    it('groups values and puts the most used first', () => {
        const tokens = tallyTokens(
            root([
                heading('Title', 100, 2, 48),
                text('One', 200),
                text('Two', 240),
                button('Start', '#635bff'),
            ]),
        );

        expect(tokens.fonts).toEqual([
            { value: 'Inter', uses: 3 },
            { value: 'Sohne', uses: 1 },
        ]);
        expect(tokens.sizes[0]).toEqual({ value: 16, uses: 2 });
        // Ties keep the order the tree is read in (the section first).
        expect(tokens.surfaces).toEqual([
            { value: '#f6f9fc', uses: 1 },
            { value: '#635bff', uses: 1 },
        ]);
        expect(tokens.radii).toEqual([{ value: 999, uses: 1 }]);
        expect(tokens.gaps).toEqual([{ value: '32', uses: 1 }]);
        expect(tokens.paddings).toContainEqual({
            value: '12 20 12 20',
            uses: 1,
        });
    });

    it('skips zero gaps and keeps at most the limit per group', () => {
        const many = Array.from({ length: 12 }, (_, index) =>
            text(`Line ${index}`, index * 30, {
                style: { size: 10 + index, color: '#000000' },
            }),
        );
        const tree = root(many);
        tree.layout.gap = 0;

        const tokens = tallyTokens(tree);

        expect(tokens.sizes).toHaveLength(TOKEN_LIMIT);
        expect(tokens.gaps).toEqual([]);
    });

    it('returns empty groups for no tree', () => {
        expect(tallyTokens(null).fonts).toEqual([]);
    });
});

// ──────────────────────────────────────────────
// 4. pickCopy()
// ──────────────────────────────────────────────
describe('pickCopy', () => {
    it('reads the words by role in reading order', () => {
        const copy = pickCopy(
            root([
                text('PAYMENTS', 60, { style: { size: 13, color: '#635bff' } }),
                heading('Accept payments online', 100, 1, 56),
                text(
                    'A complete payments platform for businesses of every size.',
                    240,
                    { style: { size: 20, color: '#425466' } },
                ),
                button('Start now', '#635bff'),
                button('Contact sales', '#635bff1a'),
            ]),
        );

        expect(copy.eyebrow).toBe('PAYMENTS');
        expect(copy.headline).toBe('Accept payments online');
        expect(copy.subhead).toBe(
            'A complete payments platform for businesses of every size.',
        );
        // The subhead is not repeated in the body.
        expect(copy.body).toHaveLength(0);
        expect(copy.ctas).toEqual([
            { text: 'Start now', href: '/start', filled: true },
            { text: 'Contact sales', href: '/start', filled: false },
        ]);
    });

    // The Cal.com hero (2026-12-12): a "NEW" pill above the headline, a
    // white button on a white section, icon-only links under the CTAs.
    it('keeps badges, white-on-white buttons and icon links apart', () => {
        const badge = {
            ...button('NEW Agentic scheduling', '#ffffff'),
            box: { x: 500, y: 40, w: 280, h: 32 },
        };
        const section = root([
            badge,
            heading('Where people find the time to meet', 100, 1, 80),
            button('Sign up with Google', '#242424'),
            button('Sign up with Microsoft', '#ffffff'),
            {
                type: 'icon-link',
                label: 'Continue with Claude',
                href: 'https://claude.ai',
                box: { x: 570, y: 500, w: 36, h: 36 },
            },
        ]);
        const copy = pickCopy(section, '#ffffff');

        expect(copy.badge).toEqual({
            text: 'NEW Agentic scheduling',
            href: '/start',
        });
        expect(copy.ctas).toEqual([
            { text: 'Sign up with Google', href: '/start', filled: true },
            { text: 'Sign up with Microsoft', href: '/start', filled: false },
        ]);
        expect(copy.iconLinks).toEqual([
            { label: 'Continue with Claude', href: 'https://claude.ai' },
        ]);
    });

    it('falls back to the biggest text when there is no h1 or h2', () => {
        const copy = pickCopy(
            root([
                text('Small', 100),
                text('Big claim', 200, { style: { size: 40, color: '#000' } }),
            ]),
        );

        expect(copy.headline).toBe('Big claim');
    });
});

// ──────────────────────────────────────────────
// 5. structuredData()
// ──────────────────────────────────────────────
describe('structuredData', () => {
    it('returns null for a missing or failed read', () => {
        expect(structuredData(undefined)).toBeNull();
        expect(structuredData({ error: 'section_not_found' })).toBeNull();
        expect(structuredData({ tree: null })).toBeNull();
    });

    it('marks a tree that hit the node limit', () => {
        const data = structuredData({
            size: { width: 1440, height: 600 },
            tree: root([text('Hello', 10)]),
            stats: { nodes: 220, truncated: true },
        });

        expect(data.layout.truncated).toBe(true);
        expect(data.background).toBeNull();
    });
});
