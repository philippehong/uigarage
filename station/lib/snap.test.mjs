// @vitest-environment node
/**
 * snap.test
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Helpers       - fake row profiles and sections
 * 2. findCut()     - middle of a blank band, background edges, no band
 * 3. snapBoxes()   - boxes meet on the line, overlaps and missing boxes
 * 4. rowProfile()  - reads a real PNG made with sharp
 * 5. trimTopNested() - navbar over the hero, boxes that only touch
 * 6. fillGaps()  - strips with content join neighbours, blank ones stay
 * ---------------------------------------------------------
 */

import sharp from 'sharp';
import { describe, expect, it } from 'vitest';
import {
    findCut,
    rowProfile,
    SNAP,
    fillGaps,
    snapBoxes,
    trimTopNested,
} from './snap.mjs';

// ──────────────────────────────────────────────
// 1. Helpers
// ──────────────────────────────────────────────
// A profile is built from runs: [count, 'content' | [r, g, b]].
function profile(runs) {
    const rows = [];
    for (const [count, kind] of runs) {
        for (let index = 0; index < count; index++) {
            rows.push(
                kind === 'content'
                    ? { flat: false, color: [120, 120, 120] }
                    : { flat: true, color: kind },
            );
        }
    }
    return rows;
}

const WHITE = [255, 255, 255];
const DARK = [10, 10, 12];

function section(position, boxes) {
    return { position, boxes };
}

// ──────────────────────────────────────────────
// 2. findCut()
// ──────────────────────────────────────────────
describe('findCut()', () => {
    it('puts the line in the middle of a blank band', () => {
        const rows = profile([
            [100, 'content'],
            [60, WHITE],
            [100, 'content'],
        ]);
        expect(findCut(rows, 150, 50, 200)).toEqual({ y: 130, how: 'middle' });
    });

    it('prefers a background colour change inside the band', () => {
        const rows = profile([
            [100, 'content'],
            [30, WHITE],
            [30, DARK],
            [100, 'content'],
        ]);
        expect(findCut(rows, 110, 50, 200)).toEqual({ y: 130, how: 'edge' });
    });

    it('ignores a thin border line', () => {
        const rows = profile([
            [100, 'content'],
            [20, WHITE],
            [2, DARK],
            [20, WHITE],
            [100, 'content'],
        ]);
        expect(findCut(rows, 100, 50, 200)?.how).toBe('middle');
    });

    it('returns null when the sections touch', () => {
        const rows = profile([[300, 'content']]);
        expect(findCut(rows, 150, 50, 250)).toBeNull();
    });

    it('needs a band of at least minBandPx rows', () => {
        const rows = profile([
            [100, 'content'],
            [SNAP.minBandPx - 1, WHITE],
            [100, 'content'],
        ]);
        expect(findCut(rows, 100, 50, 200)).toBeNull();
    });
});

// ──────────────────────────────────────────────
// 3. snapBoxes()
// ──────────────────────────────────────────────
describe('snapBoxes()', () => {
    it('makes neighbours meet in the whitespace between them', () => {
        const rows = profile([
            [400, 'content'],
            [80, WHITE],
            [400, 'content'],
        ]);
        const sections = [
            section(1, { desktop: { x: 0, y: 0, width: 1440, height: 420 } }),
            section(2, {
                desktop: { x: 0, y: 460, width: 1440, height: 420 },
            }),
        ];

        expect(snapBoxes(sections, 'desktop', rows)).toBe(1);
        expect(sections[0].boxes.desktop).toEqual({
            x: 0,
            y: 0,
            width: 1440,
            height: 440,
        });
        expect(sections[1].boxes.desktop).toEqual({
            x: 0,
            y: 440,
            width: 1440,
            height: 440,
        });
    });

    it('with onlyOverlaps, leaves neighbours that do not overlap alone', () => {
        // Same page as above, but the backfill only fixes overlaps.
        const rows = profile([
            [400, 'content'],
            [80, WHITE],
            [400, 'content'],
        ]);
        const upper = { x: 0, y: 0, width: 1440, height: 420 };
        const lower = { x: 0, y: 460, width: 1440, height: 420 };
        const sections = [
            section(1, { desktop: { ...upper } }),
            section(2, { desktop: { ...lower } }),
        ];

        expect(
            snapBoxes(sections, 'desktop', rows, { onlyOverlaps: true }),
        ).toBe(0);
        expect(sections[0].boxes.desktop).toEqual(upper);
        expect(sections[1].boxes.desktop).toEqual(lower);
    });

    it('with onlyOverlaps, still fixes a partial overlap', () => {
        const rows = profile([
            [520, 'content'],
            [60, WHITE],
            [620, 'content'],
        ]);
        const sections = [
            section(1, { desktop: { x: 0, y: 0, width: 1440, height: 700 } }),
            section(2, { desktop: { x: 0, y: 400, width: 1440, height: 800 } }),
        ];

        expect(
            snapBoxes(sections, 'desktop', rows, { onlyOverlaps: true }),
        ).toBe(1);
        expect(
            sections[0].boxes.desktop.y + sections[0].boxes.desktop.height,
        ).toBe(sections[1].boxes.desktop.y);
    });

    it('keeps the DOM boxes when there is no blank band', () => {
        const rows = profile([[900, 'content']]);
        const upper = { x: 0, y: 0, width: 390, height: 400 };
        const lower = { x: 0, y: 410, width: 390, height: 400 };
        const sections = [
            section(1, { mobile: { ...upper } }),
            section(2, { mobile: { ...lower } }),
        ];

        expect(snapBoxes(sections, 'mobile', rows)).toBe(0);
        expect(sections[0].boxes.mobile).toEqual(upper);
        expect(sections[1].boxes.mobile).toEqual(lower);
    });

    it('leaves overlapping boxes alone (a sticky header over the hero)', () => {
        const rows = profile([
            [100, 'content'],
            [100, WHITE],
            [700, 'content'],
        ]);
        const sections = [
            section(1, { desktop: { x: 0, y: 0, width: 1440, height: 120 } }),
            section(2, { desktop: { x: 0, y: 0, width: 1440, height: 800 } }),
        ];

        expect(snapBoxes(sections, 'desktop', rows)).toBe(0);
    });

    it('cuts a partial overlap in the blank band inside it (a gradient running past a card)', () => {
        // Arrange: the upper block runs to 700, the lower one starts at
        // 400. Rows 520-580 are blank: the only clean place for a line.
        const rows = profile([
            [520, 'content'],
            [60, WHITE],
            [620, 'content'],
        ]);
        const sections = [
            section(1, { desktop: { x: 0, y: 0, width: 1440, height: 700 } }),
            section(2, { desktop: { x: 0, y: 400, width: 1440, height: 800 } }),
        ];

        // Act
        expect(snapBoxes(sections, 'desktop', rows)).toBe(1);

        // Assert: one shared line, no pixel in both sections
        expect(sections[0].boxes.desktop).toEqual({
            x: 0,
            y: 0,
            width: 1440,
            height: 550,
        });
        expect(sections[1].boxes.desktop).toEqual({
            x: 0,
            y: 550,
            width: 1440,
            height: 650,
        });
    });

    it('cuts a partial overlap in its middle when no band is blank', () => {
        const rows = profile([[1200, 'content']]);
        const sections = [
            section(1, { desktop: { x: 0, y: 0, width: 1440, height: 700 } }),
            section(2, { desktop: { x: 0, y: 400, width: 1440, height: 800 } }),
        ];

        expect(snapBoxes(sections, 'desktop', rows)).toBe(1);
        expect(sections[0].boxes.desktop.height).toBe(550);
        expect(sections[1].boxes.desktop.y).toBe(550);
    });

    it('leaves sections far apart alone (a block missing on mobile)', () => {
        // Arrange: 2,000 blank rows between two sections, as when the
        // blocks in between were not found again on mobile.
        const rows = profile([
            [400, 'content'],
            [2000, WHITE],
            [400, 'content'],
        ]);
        const upper = { x: 0, y: 0, width: 390, height: 400 };
        const lower = { x: 0, y: 2400, width: 390, height: 400 };
        const sections = [
            section(1, { mobile: { ...upper } }),
            section(2, { mobile: { ...lower } }),
        ];

        // Act + Assert: neither box grows across the hole.
        expect(snapBoxes(sections, 'mobile', rows)).toBe(0);
        expect(sections[0].boxes.mobile).toEqual(upper);
        expect(sections[1].boxes.mobile).toEqual(lower);
    });

    it('only touches the given device and skips sections without a box there', () => {
        const rows = profile([
            [400, 'content'],
            [80, WHITE],
            [400, 'content'],
        ]);
        const tablet = { x: 0, y: 0, width: 768, height: 420 };
        const sections = [
            section(1, {
                desktop: { x: 0, y: 0, width: 1440, height: 420 },
                tablet: { ...tablet },
            }),
            section(2, {
                desktop: { x: 0, y: 460, width: 1440, height: 420 },
            }),
        ];

        expect(snapBoxes(sections, 'tablet', rows)).toBe(0);
        expect(sections[0].boxes.tablet).toEqual(tablet);
        expect(sections[1].boxes.desktop.y).toBe(460);
    });
});

// ──────────────────────────────────────────────
// 4. rowProfile()
// ──────────────────────────────────────────────
describe('rowProfile()', () => {
    it('marks blank rows flat and content rows not flat', async () => {
        // A 2x master of 100 x 60 CSS px: noise on top, white below.
        const width = 200;
        const height = 120;
        const pixels = Buffer.alloc(width * height * 3, 255);
        for (let y = 0; y < 60; y++) {
            for (let x = 0; x < width; x++) {
                const value = (x * 37 + y * 11) % 256;
                pixels.fill(
                    value,
                    (y * width + x) * 3,
                    (y * width + x) * 3 + 3,
                );
            }
        }
        const png = await sharp(pixels, {
            raw: { width, height, channels: 3 },
        })
            .png()
            .toBuffer();

        const rows = await rowProfile(png, 60);

        expect(rows).toHaveLength(60);
        expect(rows[5].flat).toBe(false);
        expect(rows[55].flat).toBe(true);
        expect(rows[55].color.map(Math.round)).toEqual(WHITE);
    });
});

// ──────────────────────────────────────────────
// 5. trimTopNested()
// ──────────────────────────────────────────────
describe('trimTopNested', () => {
    const box = (y, height) => ({
        boxes: { desktop: { x: 0, y, width: 1440, height } },
    });

    it('starts the hero below a navbar that floats over it (Raycast)', () => {
        // Arrange - both boxes start at the top of the page
        const navbar = box(0, 92);
        const hero = box(0, 957);
        const next = box(1180, 3356);

        // Act
        const trimmed = trimTopNested([hero, navbar, next], 'desktop');

        // Assert
        expect(trimmed).toBe(1);
        expect(navbar.boxes.desktop).toMatchObject({ y: 0, height: 92 });
        expect(hero.boxes.desktop).toMatchObject({ y: 92, height: 865 });
        expect(next.boxes.desktop).toMatchObject({ y: 1180, height: 3356 });
    });

    it('leaves boxes that follow each other, or are the same size, alone', () => {
        // Arrange - a normal stack, and two boxes of the same size
        const first = box(0, 500);
        const second = box(500, 400);
        const twinA = box(2000, 300);
        const twinB = box(2000, 320);

        // Act + Assert - 20 px apart is less than keepPx, so no trim
        expect(trimTopNested([first, second, twinA, twinB], 'desktop')).toBe(0);
        expect(second.boxes.desktop.y).toBe(500);
        expect(twinB.boxes.desktop.y).toBe(2000);
    });
});

// ──────────────────────────────────────────────
// 6. fillGaps()
// ──────────────────────────────────────────────
describe('fillGaps', () => {
    const at = (type, y, height) => ({
        section_type: type,
        boxes: { desktop: { x: 0, y, width: 1440, height } },
    });

    it('gives a button under the hero to the hero (Raycast)', () => {
        // Arrange - hero ends at 300, a button at 300-319, blank to 400
        const hero = at('hero', 0, 300);
        const next = at('feature-highlight', 400, 200);
        const rows = profile([
            [300, 'content'],
            [20, 'content'],
            [80, DARK],
            [200, 'content'],
        ]);

        // Act
        const filled = fillGaps([hero, next], 'desktop', rows);

        // Assert - the line sits in the middle of the blank band (320-399)
        expect(filled).toBe(1);
        expect(hero.boxes.desktop).toMatchObject({ y: 0, height: 360 });
        expect(next.boxes.desktop).toMatchObject({ y: 360, height: 240 });
    });

    it('gives a strip under a navbar to the section below', () => {
        // Arrange - the top of the hero background, with no blank band
        const navbar = at('navbar', 0, 92);
        const hero = at('hero', 236, 600);
        const rows = profile([[836, 'content']]);

        // Act
        fillGaps([navbar, hero], 'desktop', rows);

        // Assert
        expect(navbar.boxes.desktop).toMatchObject({ y: 0, height: 92 });
        expect(hero.boxes.desktop).toMatchObject({ y: 92, height: 744 });
    });

    it('gives the strip after the last section to that section', () => {
        // Arrange - gallery cards run 60 px past the last box
        const gallery = at('gallery', 0, 500);
        const rows = profile([[560, 'content']]);

        // Act
        fillGaps([gallery], 'desktop', rows);

        // Assert
        expect(gallery.boxes.desktop.height).toBe(560);
    });

    it('leaves blank strips and very tall strips alone', () => {
        // Arrange - a 100 px blank strip, then a 500 px strip with content
        const a = at('hero', 0, 200);
        const b = at('feature-highlight', 300, 200);
        const c = at('footer', 1000, 200);
        const rows = profile([
            [200, 'content'],
            [100, WHITE],
            [200, 'content'],
            [500, 'content'],
            [200, 'content'],
        ]);

        // Act + Assert
        expect(fillGaps([a, b, c], 'desktop', rows)).toBe(0);
        expect(b.boxes.desktop).toMatchObject({ y: 300, height: 200 });
        expect(c.boxes.desktop).toMatchObject({ y: 1000, height: 200 });
    });
});
