// @vitest-environment node
/**
 * sections.test
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Helpers          - a block shaped like measure.mjs output
 * 2. classifyBlock()  - landmark and content rules
 * 3. clampBox()       - boxes always fit the master
 * 4. buildSections()  - the result list the server validates
 * 5. mergeIntroBlocks() and blockKey() - merged parts keep their paths
 * 6. Structures       - layout, tokens and copy added, never renamed
 * 7. tidyBlocks()     - no section is only a small title: taller
 *                      titles and spacers join a neighbour
 * 8. Rule order       - title merge on blocks, then mergeSameType()
 * 9. dropWrappers()   - a block holding 2+ blocks is dropped
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import {
    blockKey,
    buildSections,
    clampBox,
    headingKey,
    classifyBlock,
    dropWrappers,
    MAX_SECTIONS,
    groupBlocks,
    isFilterBar,
    isTitleOnly,
    mergeIntroBlocks,
    mergeSameType,
    tidyBlocks,
    titleOnlyLeft,
} from './sections.mjs';

// ──────────────────────────────────────────────
// 1. Helpers
// ──────────────────────────────────────────────
function block(overrides = {}) {
    const top = overrides.top ?? 1000;
    const height = overrides.height ?? 600;
    return {
        path: `body > :nth-child(${top})`,
        tag: 'section',
        role: null,
        top,
        height,
        isFirst: false,
        isLast: false,
        isBeforeFooter: false,
        text: 'Some words about the product.',
        textLength: 300,
        headings: ['A heading'],
        buttons: 0,
        buttonLabels: [],
        links: 0,
        images: 0,
        videos: 0,
        details: 0,
        quotes: 0,
        inputs: 0,
        emailInputs: 0,
        background: 'rgb(255, 255, 255)',
        accents: [],
        boxes: { desktop: { x: 0, y: top, width: 1440, height } },
        ...overrides,
    };
}

const SIZES = {
    desktop: { cssWidth: 1440, height: 5000 },
    mobile: { cssWidth: 390, height: 9000 },
};

// ──────────────────────────────────────────────
// 2. classifyBlock()
// ──────────────────────────────────────────────
describe('classifyBlock', () => {
    it('trusts header and footer landmarks', () => {
        expect(classifyBlock(block({ tag: 'header', isFirst: true }))).toEqual({
            type: 'navbar',
            certain: true,
        });
        expect(classifyBlock(block({ tag: 'footer' }))).toEqual({
            type: 'footer',
            certain: true,
        });
    });

    it('calls the first content block the hero', () => {
        expect(classifyBlock(block({ isFirstContent: true })).type).toBe(
            'hero',
        );
    });

    it('needs prices per period for a pricing table', () => {
        const pricing = block({
            text: '$29 / month billed annually. $99 per month for teams.',
        });
        const mockup = block({ text: 'Total $1,240.00 Paid $95.00' });

        expect(classifyBlock(pricing).type).toBe('pricing-table');
        expect(classifyBlock(mockup).type).not.toBe('pricing-table');
    });

    it.each([
        [{ details: 4 }, 'faq'],
        [{ inputs: 1, emailInputs: 1 }, 'newsletter-signup'],
        [{ inputs: 4 }, 'contact-form'],
        [{ quotes: 2 }, 'testimonials'],
        [{ images: 8, textLength: 50, headings: [] }, 'logo-cloud'],
        [
            {
                text: '135+ countries, 99.999% uptime, 200M+ users',
                textLength: 60,
            },
            'stats-and-metrics',
        ],
        [{ isBeforeFooter: true, buttons: 2, textLength: 120 }, 'cta-banner'],
        [{ headings: ['a', 'b', 'c', 'd'] }, 'features-grid'],
        [{}, 'feature-highlight'],
    ])('reads %o as %s', (features, type) => {
        expect(classifyBlock(block(features)).type).toBe(type);
    });
});

// ──────────────────────────────────────────────
// 3. clampBox()
// ──────────────────────────────────────────────
describe('clampBox', () => {
    it('rounds outwards to whole pixels', () => {
        expect(
            clampBox(
                { x: 0.4, y: 10.6, width: 1439.2, height: 50.1 },
                1440,
                5000,
            ),
        ).toEqual({ x: 0, y: 10, width: 1440, height: 51 });
    });

    it('makes every section span the full page width', () => {
        // A block inside a centered 1200 px container.
        expect(
            clampBox({ x: 120, y: 900, width: 1200, height: 600 }, 1440, 5000),
        ).toEqual({ x: 0, y: 900, width: 1440, height: 600 });
        // A narrow card column on mobile.
        expect(
            clampBox({ x: 24, y: 300, width: 200, height: 400 }, 390, 5000),
        ).toEqual({ x: 0, y: 300, width: 390, height: 400 });
    });

    it('trims a box at the right edge and at the height cut', () => {
        expect(
            clampBox({ x: -20, y: 4900, width: 1500, height: 400 }, 1440, 5000),
        ).toEqual({ x: 0, y: 4900, width: 1440, height: 100 });
    });

    it('drops boxes below the cut or too thin to use', () => {
        expect(
            clampBox({ x: 0, y: 6000, width: 1440, height: 400 }, 1440, 5000),
        ).toBeNull();
        expect(
            clampBox({ x: 0, y: 4990, width: 1440, height: 400 }, 1440, 5000),
        ).toBeNull();
    });

    it('drops boxes that lie wholly beside the page', () => {
        // Off-screen carousel slides, to the right and to the left.
        expect(
            clampBox({ x: 1440, y: 100, width: 1200, height: 400 }, 1440, 5000),
        ).toBeNull();
        expect(
            clampBox(
                { x: -1300, y: 100, width: 1200, height: 400 },
                1440,
                5000,
            ),
        ).toBeNull();
    });
});

// ──────────────────────────────────────────────
// 4. buildSections()
// ──────────────────────────────────────────────
describe('buildSections', () => {
    it('builds positions, types and per-device boxes', () => {
        const blocks = [
            block({
                tag: 'header',
                isFirst: true,
                top: 0,
                height: 80,
                links: 6,
            }),
            block({
                top: 80,
                height: 700,
                boxes: {
                    desktop: { x: 0, y: 80, width: 1440, height: 700 },
                    mobile: { x: 0, y: 80, width: 390, height: 1200 },
                },
            }),
            block({ tag: 'footer', top: 780, height: 400, isLast: true }),
        ];

        const sections = buildSections(blocks, SIZES);

        expect(
            sections.map((section) => [section.position, section.section_type]),
        ).toEqual([
            [1, 'navbar'],
            [2, 'hero'],
            [3, 'footer'],
        ]);
        expect(sections[1].boxes.mobile).toEqual({
            x: 0,
            y: 80,
            width: 390,
            height: 1200,
        });
        expect(sections[1].uncertain_fields).toContain('section_type');
        expect(sections[0].uncertain_fields).not.toContain('section_type');
    });

    it('skips headings editors rejected and uses types they corrected', () => {
        const blocks = [
            block({ top: 0, height: 600, headings: ['Ship faster'] }),
            block({
                top: 600,
                height: 300,
                headings: ['Join us at  Sessions'],
            }),
            block({
                top: 900,
                height: 500,
                headings: ['What our customers say'],
            }),
        ];
        const lessons = {
            skip_headings: ['join us at sessions'],
            type_by_heading: { 'what our customers say': 'testimonials' },
        };

        const sections = buildSections(blocks, SIZES, lessons);

        expect(sections.map((section) => section.section_type)).toEqual([
            'hero',
            'testimonials',
        ]);
        // Still marked unsure, so an editor checks the learned type.
        expect(sections[1].uncertain_fields).toContain('section_type');
    });

    it('lets a real header landmark beat a lesson', () => {
        const sections = buildSections(
            [
                block({
                    tag: 'header',
                    isFirst: true,
                    top: 0,
                    height: 80,
                    headings: ['Menu'],
                }),
            ],
            SIZES,
            { type_by_heading: { menu: 'hero' } },
        );

        expect(sections[0].section_type).toBe('navbar');
    });

    it('names sections by type only, never by the page heading', () => {
        const sections = buildSections(
            [block({ top: 0, height: 600, headings: ['GitHub Platform'] })],
            SIZES,
        );

        expect(sections[0].title).toBeNull();
        expect(sections[0].uncertain_fields).not.toContain('title');
        expect(sections[0].structured_data.copy.headings).toEqual([
            'GitHub Platform',
        ]);
    });

    it('makes every box full width on every device', () => {
        // Arrange: narrow, offset DOM boxes on all three devices.
        const blocks = [
            block({
                top: 200,
                boxes: {
                    desktop: { x: 120, y: 200, width: 1200, height: 600 },
                    tablet: { x: 32, y: 220, width: 704, height: 700 },
                    mobile: { x: 16, y: 240, width: 358, height: 900 },
                },
            }),
        ];

        // Act
        const { boxes } = buildSections(blocks, {
            ...SIZES,
            tablet: { cssWidth: 768, height: 8000 },
        })[0];

        // Assert: only top and bottom vary.
        expect(boxes).toEqual({
            desktop: { x: 0, y: 200, width: 1440, height: 600 },
            tablet: { x: 0, y: 220, width: 768, height: 700 },
            mobile: { x: 0, y: 240, width: 390, height: 900 },
        });
    });

    it('drops a box for a device that has no master', () => {
        const blocks = [
            block({
                boxes: {
                    desktop: { x: 0, y: 0, width: 1440, height: 500 },
                    tablet: { x: 0, y: 0, width: 768, height: 500 },
                },
            }),
        ];

        expect(Object.keys(buildSections(blocks, SIZES)[0].boxes)).toEqual([
            'desktop',
        ]);
    });

    it('leaves out blocks below the desktop height cut', () => {
        const blocks = [
            block({ top: 100 }),
            block({
                top: 6000,
                boxes: { desktop: { x: 0, y: 6000, width: 1440, height: 500 } },
            }),
        ];

        expect(buildSections(blocks, SIZES)).toHaveLength(1);
    });

    it('reads the background colour into buckets', () => {
        const [section] = buildSections(
            [
                block({
                    background: 'rgb(10, 37, 64)',
                    accents: ['rgb(10, 37, 64)', 'rgb(251, 140, 0)'],
                }),
            ],
            SIZES,
        );

        expect(section.colors).toEqual({
            background: 'blue',
            accent: 'orange',
            tones: ['dark'],
        });
    });

    it('never returns more than the API allows', () => {
        // Types alternate, so the same-type merge does not join them.
        const blocks = Array.from({ length: 80 }, (_, index) =>
            block({
                top: index * 200,
                height: 150,
                images: 1,
                headings: [index % 2 ? 'Odd' : 'Even'],
            }),
        );
        const lessons = { type_by_heading: { odd: 'faq', even: 'features' } };

        expect(
            buildSections(
                blocks,
                { desktop: { cssWidth: 1440, height: 99999 } },
                lessons,
            ),
        ).toHaveLength(MAX_SECTIONS);
    });
});

describe('mergeIntroBlocks', () => {
    it('joins a short heading strip to the block below it', () => {
        const intro = block({
            top: 1000,
            height: 80,
            headings: ['Powering businesses'],
        });
        const content = block({
            top: 1100,
            height: 900,
            headings: ['Card one'],
            images: 3,
        });

        const [merged] = mergeIntroBlocks([intro, content]);

        expect(merged.headings).toEqual(['Powering businesses', 'Card one']);
        expect(merged.boxes.desktop).toEqual({
            x: 0,
            y: 1000,
            width: 1440,
            height: 1000,
        });
        expect(merged.paths).toEqual([intro.path, content.path]);
        expect(blockKey(merged)).toBe(`${intro.path} + ${content.path}`);
    });

    it('keys an unmerged block by its own path', () => {
        const single = block({ top: 500 });

        expect(blockKey(single)).toBe(single.path);
    });
});

// ──────────────────────────────────────────────
// 6. Structures
// ──────────────────────────────────────────────
// What structure.mjs reads for one section (shared by the tests below).
const structure = {
    size: { width: 1440, height: 600 },
    background: { color: '#0a2540', image: null },
    tree: {
        type: 'box',
        tag: 'section',
        box: { x: 0, y: 0, w: 1440, h: 600 },
        layout: { display: 'flex', gap: '24' },
        children: [
            {
                type: 'heading',
                level: 1,
                text: 'Financial infrastructure',
                lines: 2,
                box: { x: 80, y: 100, w: 700, h: 140 },
                style: {
                    font: 'Sohne',
                    size: 64,
                    weight: 500,
                    color: '#ffffff',
                },
            },
        ],
    },
    stats: { nodes: 2, truncated: false },
};

describe('buildSections with structures', () => {
    it('adds layout, tokens and copy next to the station fields', () => {
        // Arrange
        const hero = block({ top: 0, isFirst: true, buttonLabels: ['Start'] });

        // Act
        const [section] = buildSections(
            [hero],
            SIZES,
            {},
            {
                [blockKey(hero)]: structure,
            },
        );

        // Assert
        const data = section.structured_data;
        expect(data.copy.headings).toEqual(['A heading']);
        expect(data.copy.buttons).toEqual(['Start']);
        expect(data.copy.headline).toBe('Financial infrastructure');
        expect(data.counts).toBeDefined();
        expect(data.layout.tree.children[0].lines).toBe(2);
        expect(data.tokens.sizes).toEqual([{ value: 64, uses: 1 }]);
        expect(data.background.color).toBe('#0a2540');
    });

    it('applies lessons and structures together', () => {
        // Arrange: review taught this heading's type, and the page read
        // gave the same block a structure.
        const hero = block({ top: 0, isFirst: true });
        const quotes = block({
            top: 700,
            height: 500,
            headings: ['What our customers say'],
        });
        const lessons = {
            type_by_heading: { 'what our customers say': 'testimonials' },
        };

        // Act
        const sections = buildSections([hero, quotes], SIZES, lessons, {
            [blockKey(quotes)]: structure,
        });

        // Assert
        expect(sections[1].section_type).toBe('testimonials');
        expect(sections[1].structured_data.layout).toBeDefined();
        expect(sections[0].structured_data.layout).toBeUndefined();
    });

    it('keeps the station fields alone when there is no structure', () => {
        const [section] = buildSections([block({ top: 0 })], SIZES, {}, {});

        expect(Object.keys(section.structured_data)).toEqual([
            'copy',
            'counts',
            'text',
        ]);
    });

    it('ignores a structure the page could not read', () => {
        const hero = block({ top: 0 });
        const [section] = buildSections(
            [hero],
            SIZES,
            {},
            {
                [blockKey(hero)]: { error: 'section_not_found' },
            },
        );

        expect(section.structured_data.layout).toBeUndefined();
    });
});

// ──────────────────────────────────────────────
// headingKey()
// ──────────────────────────────────────────────
describe('buildSections text for search', () => {
    it('stores the words, image alts and icon labels as structured_data.text', () => {
        const [section] = buildSections(
            [
                block({
                    top: 0,
                    searchParts: [
                        'Pay  online\nfast',
                        'Card reader photo',
                        'Search',
                    ],
                }),
            ],
            SIZES,
        );

        expect(section.structured_data.text).toBe(
            'Pay online fast Card reader photo Search',
        );
    });

    it('keeps the text of both halves when same-type sections merge', () => {
        const lessons = {
            type_by_heading: { one: 'pricing-table', two: 'pricing-table' },
        };
        const sections = buildSections(
            [
                block({
                    top: 0,
                    headings: ['One'],
                    searchParts: ['Starter plan'],
                }),
                block({
                    top: 600,
                    headings: ['Two'],
                    searchParts: ['Team plan'],
                }),
            ],
            SIZES,
            lessons,
        );

        expect(sections).toHaveLength(1);
        expect(sections[0].structured_data.text).toBe('Starter plan Team plan');
    });
});

describe('headingKey', () => {
    it('matches the server: lowercase, spaces collapsed, 120 chars', () => {
        expect(headingKey('  What our\n Customers  SAY ')).toBe(
            'what our customers say',
        );
        expect(headingKey(undefined)).toBe('');
        expect(headingKey('x'.repeat(200))).toHaveLength(120);
    });
});

describe('mergeSameType', () => {
    it('joins two pricing tables in a row into one section', () => {
        // Arrange - hero, two pricing blocks, footer (types from lessons)
        const lessons = {
            type_by_heading: {
                'pricing that fits': 'pricing-table',
                'start building': 'pricing-table',
            },
        };
        const blocks = [
            block({ top: 0, height: 700, headings: ['Ship faster'] }),
            block({
                top: 700,
                height: 500,
                headings: ['Pricing that fits'],
                buttonLabels: ['Get started'],
                buttons: 1,
                boxes: {
                    desktop: { x: 0, y: 700, width: 1440, height: 500 },
                    mobile: { x: 0, y: 900, width: 390, height: 800 },
                },
            }),
            block({
                top: 1200,
                height: 900,
                headings: ['Start building'],
                buttonLabels: ['Start now'],
                buttons: 2,
                boxes: {
                    desktop: { x: 0, y: 1200, width: 1440, height: 900 },
                    mobile: { x: 0, y: 1700, width: 390, height: 1500 },
                },
            }),
            block({ tag: 'footer', top: 2100, height: 400, isLast: true }),
        ];

        // Act
        const sections = buildSections(blocks, SIZES, lessons);

        // Assert - one pricing section covering both, positions renumbered
        expect(
            sections.map((section) => [section.position, section.section_type]),
        ).toEqual([
            [1, 'hero'],
            [2, 'pricing-table'],
            [3, 'footer'],
        ]);
        expect(sections[1].boxes.desktop).toEqual({
            x: 0,
            y: 700,
            width: 1440,
            height: 1400,
        });
        expect(sections[1].boxes.mobile).toEqual({
            x: 0,
            y: 900,
            width: 390,
            height: 2300,
        });
        expect(sections[1].structured_data.copy.headings).toEqual([
            'Pricing that fits',
            'Start building',
        ]);
        expect(sections[1].structured_data.counts.buttons).toBe(3);
    });

    it('leaves different neighbours alone', () => {
        const sections = [
            { position: 1, section_type: 'hero' },
            { position: 2, section_type: 'faq' },
        ];

        expect(mergeSameType(sections)).toEqual(sections);
    });
});

describe('tiny blocks', () => {
    it('joins a title with a small search box to the block below', () => {
        // Arrange - "Explore pricing for all products" with a filter input
        const title = block({
            top: 2383,
            height: 36,
            inputs: 1,
            buttons: 1,
            headings: ['Explore pricing for all products'],
        });
        const content = block({ top: 2419, height: 1500, images: 2 });

        // Act
        const merged = mergeIntroBlocks([
            block({ top: 0, isFirst: true }),
            title,
            content,
        ]);

        // Assert - two blocks left, the second starts at the title
        expect(merged).toHaveLength(2);
        expect(merged[1].top).toBe(2383);
        expect(merged[1].headings[0]).toBe('Explore pricing for all products');
        expect(merged[1].inputs).toBe(1);
    });

    it('joins a tiny block above the footer to the block above it', () => {
        const content = block({ top: 1000, height: 600, images: 1 });
        const tiny = block({ top: 1600, height: 40, inputs: 1 });
        const footer = block({ tag: 'footer', top: 1640, height: 400 });

        const merged = mergeIntroBlocks([content, tiny, footer]);

        expect(merged.map((item) => item.tag)).toEqual(['section', 'footer']);
        expect(merged[0].height).toBe(640);
        expect(merged[0].boxes.desktop).toEqual({
            x: 0,
            y: 1000,
            width: 1440,
            height: 640,
        });
    });
});

// ──────────────────────────────────────────────
// 7. tidyBlocks()
// ──────────────────────────────────────────────
// A short title: a heading and one line, no pictures, 120 px tall.
const title = (top, overrides = {}) =>
    block({
        top,
        height: 120,
        headings: ['Explore pricing for all products'],
        text: 'Explore pricing for all products',
        textLength: 32,
        ...overrides,
    });
const content = (top, overrides = {}) =>
    block({ top, height: 900, images: 4, textLength: 1200, ...overrides });
const tops = (list) => list.map((item) => [item.top, item.height]);

describe('isTitleOnly', () => {
    it('knows a heading with a short line, and an eyebrow label', () => {
        expect(isTitleOnly(title(1000))).toBe(true);
        expect(
            isTitleOnly(
                title(1000, { headings: [], text: 'COMPANIES', textLength: 9 }),
            ),
        ).toBe(true);
    });

    it('does not count blocks with pictures, forms, many buttons or much text', () => {
        expect(isTitleOnly(title(1000, { images: 1 }))).toBe(false);
        expect(isTitleOnly(title(1000, { inputs: 1 }))).toBe(false);
        expect(isTitleOnly(title(1000, { buttons: 3 }))).toBe(false);
        expect(isTitleOnly(title(1000, { textLength: 400 }))).toBe(false);
        expect(isTitleOnly(title(1000, { height: 500 }))).toBe(false);
        expect(isTitleOnly(title(1000, { isFirst: true }))).toBe(false);
        expect(isTitleOnly(title(1000, { tag: 'footer' }))).toBe(false);
        // stripe.com/pricing "More ways to get started" with its options.
        expect(
            isTitleOnly(
                title(1000, {
                    headings: ['More ways to get started', 'Custom pricing'],
                }),
            ),
        ).toBe(false);
    });
});

describe('isFilterBar', () => {
    const tabs = (top, overrides = {}) =>
        block({
            top,
            height: 48,
            headings: [],
            text: 'All Corporate Engineering Industry Product',
            textLength: 42,
            buttons: 5,
            ...overrides,
        });

    it('joins blog filter tabs to the post list below (stripe.com/blog)', () => {
        const tidy = tidyBlocks([content(0), tabs(1000), content(1100)]);

        expect(tops(tidy)).toEqual([
            [0, 900],
            [1000, 1000],
        ]);
    });

    it('is not a block with a heading, pictures or a tall body', () => {
        expect(isFilterBar(tabs(1000))).toBe(true);
        expect(isFilterBar(tabs(1000, { headings: ['Blog'] }))).toBe(false);
        expect(isFilterBar(tabs(1000, { images: 6 }))).toBe(false);
        expect(isFilterBar(tabs(1000, { height: 300 }))).toBe(false);
        expect(isFilterBar(tabs(1000, { buttons: 1 }))).toBe(false);
    });
});

describe('tidyBlocks', () => {
    it('joins a title to the content below it', () => {
        // Arrange: stripe.com/pricing, "Explore pricing for all products"
        // above the payments section.
        const blocks = [content(0), title(1000), content(1200)];

        // Act
        const tidy = tidyBlocks(blocks);

        // Assert
        expect(tops(tidy)).toEqual([
            [0, 900],
            [1000, 1100],
        ]);
        expect(tidy[1].headings[0]).toBe('Explore pricing for all products');
        expect(tidy[1].images).toBe(4);
    });

    it('joins a title above the footer to the section above instead', () => {
        const blocks = [
            content(0),
            title(1000),
            block({ top: 1200, height: 400, tag: 'footer' }),
        ];

        const tidy = tidyBlocks(blocks);

        expect(tops(tidy)).toEqual([
            [0, 1120],
            [1200, 400],
        ]);
        expect(tidy[1].tag).toBe('footer');
    });

    it('keeps a closing call to action above the footer', () => {
        const blocks = [
            content(0),
            title(1000, { buttons: 1, buttonLabels: ['Start now'] }),
            block({ top: 1200, height: 400, tag: 'footer' }),
        ];

        expect(tidyBlocks(blocks)).toHaveLength(3);
    });

    it('joins two titles in a row and the content under them', () => {
        const blocks = [content(0), title(1000), title(1150), content(1300)];

        expect(tops(tidyBlocks(blocks))).toEqual([
            [0, 900],
            [1000, 1200],
        ]);
    });

    it('joins an empty spacer to the section above', () => {
        const spacer = block({
            top: 900,
            height: 300,
            headings: [],
            text: '',
            textLength: 0,
        });

        expect(tops(tidyBlocks([content(0), spacer, content(1200)]))).toEqual([
            [0, 1200],
            [1200, 900],
        ]);
    });

    it('keeps real sections and the first block alone', () => {
        const blocks = [
            title(0, { isFirst: true }),
            content(120),
            content(1020),
        ];

        expect(tidyBlocks(blocks)).toHaveLength(3);
    });
});

describe('buildSections never returns a title-only section', () => {
    it('merges titles on every device, full width', () => {
        // Arrange: the title is measured on desktop and mobile.
        const blocks = [
            content(0),
            title(1000, {
                boxes: {
                    desktop: { x: 200, y: 1000, width: 900, height: 120 },
                    mobile: { x: 16, y: 1500, width: 300, height: 160 },
                },
            }),
            content(1200, {
                boxes: {
                    desktop: { x: 0, y: 1200, width: 1440, height: 900 },
                    mobile: { x: 0, y: 1700, width: 390, height: 1400 },
                },
            }),
        ];

        // Act
        const sections = buildSections(blocks, SIZES);

        // Assert: one section from the title down, on both devices.
        expect(sections).toHaveLength(2);
        expect(sections[1].boxes).toEqual({
            desktop: { x: 0, y: 1000, width: 1440, height: 1100 },
            mobile: { x: 0, y: 1500, width: 390, height: 1600 },
        });
        expect(sections[1].structured_data.copy.headings[0]).toBe(
            'Explore pricing for all products',
        );
    });

    it('applies a learned type to the content, not the title above it', () => {
        // The title is 300 px, too tall for mergeIntroBlocks(), so it is
        // joined by tidyBlocks(), after the lesson key is fixed.
        const blocks = [
            content(0),
            title(900, { height: 300 }),
            content(1200, { headings: ['What our customers say'] }),
        ];
        const lessons = {
            type_by_heading: { 'what our customers say': 'testimonials' },
        };

        const sections = buildSections(blocks, SIZES, lessons);

        expect(sections[1].section_type).toBe('testimonials');
    });

    it('leaves no title-only group behind (the final check)', () => {
        const blocks = [content(0), title(1000), content(1200), title(2200)];

        expect(titleOnlyLeft(blocks)).toBe(0);
        expect(
            tidyBlocks(blocks.map((item) => ({ ...item }))).filter(isTitleOnly),
        ).toHaveLength(0);
    });

    it('groups blocks the same way for structures', () => {
        const blocks = [content(0), title(1000), content(1200)];

        const keys = groupBlocks(blocks).map(blockKey);

        expect(keys[1]).toBe(`${blocks[1].path} + ${blocks[2].path}`);
    });
});

describe('mergeIntroBlocks and the footer', () => {
    it('does not join a heading strip to the footer', () => {
        const blocks = [
            content(0),
            block({ top: 1000, height: 150, headings: ['Still here?'] }),
            block({ top: 1150, height: 400, tag: 'footer' }),
        ];

        expect(mergeIntroBlocks(blocks)).toHaveLength(3);
    });
});

// ──────────────────────────────────────────────
// 8. Rule order
// ──────────────────────────────────────────────
// Two blocks the rules both call "testimonials" (they hold quotes).
const quotes = (top, overrides = {}) =>
    block({ top, height: 800, quotes: 3, images: 3, ...overrides });

describe('title merge, then same-type merge', () => {
    it('joins a title to its content once, then the same-type neighbour', () => {
        // Arrange: hero, a 300 px title, two testimonial blocks, footer.
        // The title is too tall for mergeIntroBlocks(), so tidyBlocks()
        // joins it; mergeSameType() then joins the two testimonials.
        const blocks = [
            content(0, { isFirst: true }),
            title(900, { height: 300, headings: ['Loved by teams'] }),
            quotes(1200, { headings: ['What our customers say'] }),
            quotes(2000, { headings: [] }),
            block({ tag: 'footer', top: 2800, height: 400, isLast: true }),
        ];

        // Act
        const sections = buildSections(blocks, SIZES);

        // Assert: one testimonials section from the title down, headings
        // listed once each, and positions renumbered.
        expect(
            sections.map((section) => [section.position, section.section_type]),
        ).toEqual([
            [1, 'hero'],
            [2, 'testimonials'],
            [3, 'footer'],
        ]);
        expect(sections[1].boxes.desktop).toEqual({
            x: 0,
            y: 900,
            width: 1440,
            height: 1900,
        });
        expect(sections[1].structured_data.copy.headings).toEqual([
            'Loved by teams',
            'What our customers say',
        ]);
        expect(titleOnlyLeft(blocks)).toBe(0);
    });

    it('keeps the first half richer copy when same-type sections join', () => {
        const first = quotes(900, { headings: ['What our customers say'] });
        const blocks = [
            content(0, { isFirst: true }),
            first,
            quotes(1700, { headings: [] }),
        ];

        const sections = buildSections(
            blocks,
            SIZES,
            {},
            {
                [blockKey(first)]: structure,
            },
        );

        expect(sections).toHaveLength(2);
        expect(sections[1].structured_data.copy.headline).toBe(
            'Financial infrastructure',
        );
        expect(sections[1].structured_data.layout).toBeDefined();
    });
});

// ──────────────────────────────────────────────
// 9. dropWrappers()
// ──────────────────────────────────────────────
describe('dropWrappers', () => {
    it('drops a block that wraps the sections below it, as on Stripe Enterprise', () => {
        // Arrange - a wrapper from 1754 to the bottom, 3 sections inside
        const hero = block({ top: 0, height: 1754, headings: ['Enterprise'] });
        const wrapper = block({
            top: 1754,
            height: 3000,
            headings: ['Features'],
        });
        const inside = [
            block({ top: 1754, height: 1200 }),
            block({ top: 2954, height: 1000 }),
            block({ top: 3954, height: 800, tag: 'footer' }),
        ];

        // Act
        const kept = dropWrappers([hero, wrapper, ...inside]);

        // Assert
        expect(kept).toEqual([hero, ...inside]);
    });

    it('keeps a hero with only a navbar over its top', () => {
        const hero = block({ top: 0, height: 900 });
        const navbar = block({ top: 0, height: 76, tag: 'header' });

        expect(dropWrappers([navbar, hero])).toHaveLength(2);
    });

    it('keeps a block whose few inner blocks cover little of it', () => {
        const big = block({ top: 0, height: 2000 });
        const small = [
            block({ top: 100, height: 200 }),
            block({ top: 400, height: 200 }),
        ];

        expect(dropWrappers([big, ...small])).toContain(big);
    });

    it('drops nested wrappers and keeps the real sections', () => {
        const outer = block({ top: 0, height: 2000 });
        const middle = block({ top: 0, height: 1990 });
        const real = [
            block({ top: 0, height: 1000 }),
            block({ top: 1000, height: 990 }),
        ];

        expect(dropWrappers([outer, middle, ...real])).toEqual(real);
    });

    it('is part of groupBlocks, so no section is a wrapper', () => {
        const wrapper = block({
            top: 1000,
            height: 1200,
            headings: ['Wrapper'],
        });
        const inside = [
            block({ top: 1000, height: 600, headings: ['First'] }),
            block({ top: 1600, height: 600, headings: ['Second'] }),
        ];

        const headings = groupBlocks([wrapper, ...inside]).map(
            (b) => b.headings[0],
        );

        expect(headings).toEqual(['First', 'Second']);
    });
});
