/**
 * cut-editor tests
 *
 * The maths behind the review screen's cut editor: reading blank bands
 * from pixels, snapping a line, and moving, adding and removing lines
 * without breaking the minimum section height.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Helpers       - fake pixel rows and segments
 * 2. profileRows   - flat rows and colours from RGBA pixels
 * 3. findBands     - runs of flat rows
 * 4. snapLine      - edge, middle, out of reach
 * 5. Segment maths - move, split, merge, payload, dirty
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import {
    addSection,
    findBands,
    gapAt,
    joinGaps,
    isDirty,
    linesOf,
    mergeAt,
    moveLine,
    profileRows,
    removedIds,
    removeSegment,
    resolveOverlaps,
    SNAP,
    snapLine,
    snapOverlaps,
    splitAt,
    toPayload,
    withGaps,
} from './cut-editor.js';

// ──────────────────────────────────────────────
// 1. Helpers
// ──────────────────────────────────────────────
type Row = { flat: boolean; color: number[] };

// "c" = content (not flat), "w" = white, "g" = grey, one letter per row.
function rowsFrom(pattern: string): Row[] {
    return pattern.split('').map((letter) => ({
        flat: letter !== 'c',
        color: letter === 'g' ? [200, 200, 200] : [255, 255, 255],
    }));
}

const segments = [
    {
        id: 1,
        splitFrom: null,
        top: 0,
        bottom: 100,
        label: 'Hero',
        hidden: false,
    },
    {
        id: 2,
        splitFrom: null,
        top: 100,
        bottom: 300,
        label: 'Features',
        hidden: false,
    },
    {
        id: 3,
        splitFrom: null,
        top: 300,
        bottom: 400,
        label: 'Footer',
        hidden: false,
    },
];

// ──────────────────────────────────────────────
// 2. profileRows
// ──────────────────────────────────────────────
describe('profileRows', () => {
    it('marks a one-colour row flat and a mixed row not flat', () => {
        // Arrange: 10 px wide, row 0 white, row 1 with a black pixel in the middle
        const width = 10;
        const data = new Uint8ClampedArray(width * 2 * 4).fill(255);
        data[(1 * width + 5) * 4] = 0;
        data[(1 * width + 5) * 4 + 1] = 0;
        data[(1 * width + 5) * 4 + 2] = 0;

        // Act
        const rows = profileRows(data, width, 2);

        // Assert
        expect(rows[0].flat).toBe(true);
        expect(rows[0].color).toEqual([255, 255, 255]);
        expect(rows[1].flat).toBe(false);
    });
});

// ──────────────────────────────────────────────
// 3. findBands
// ──────────────────────────────────────────────
describe('findBands', () => {
    it('keeps runs of at least the minimum band height only', () => {
        const rows = rowsFrom('cccwwwwwwwccwwwcc');

        expect(findBands(rows)).toEqual([{ top: 3, bottom: 9 }]);
    });

    it('finds a band that runs to the end of the page', () => {
        expect(findBands(rowsFrom('ccwwwwwwww'))).toEqual([
            { top: 2, bottom: 9 },
        ]);
    });
});

// ──────────────────────────────────────────────
// 4. snapLine
// ──────────────────────────────────────────────
describe('snapLine', () => {
    it('snaps to the middle of a nearby blank band', () => {
        // Arrange: content 0-49, white 50-69, content 70+
        const rows = rowsFrom('c'.repeat(50) + 'w'.repeat(20) + 'c'.repeat(50));

        // Act + Assert: 45 is 5 px above the band
        expect(snapLine(45, rows, findBands(rows))).toBe(60);
    });

    it('snaps to a colour edge inside the band', () => {
        // Arrange: white 50-59 then grey 60-79, a visible edge at 60
        const rows = rowsFrom(
            'c'.repeat(50) + 'w'.repeat(10) + 'g'.repeat(20) + 'c'.repeat(20),
        );

        expect(snapLine(75, rows, findBands(rows))).toBe(60);
    });

    it('does not jump far inside a big flat area', () => {
        // Arrange: a 400 px solid block, the pointer near its top
        const rows = rowsFrom(
            'c'.repeat(50) + 'w'.repeat(400) + 'c'.repeat(50),
        );

        expect(snapLine(100, rows, findBands(rows))).toBe(100);
    });

    it('leaves the line alone when no band is in reach', () => {
        const rows = rowsFrom('c'.repeat(100) + 'w'.repeat(10));

        expect(snapLine(20, rows, findBands(rows))).toBe(20);
        expect(SNAP.snapPx).toBe(24);
    });
});

// ──────────────────────────────────────────────
// 5. Segment maths
// ──────────────────────────────────────────────
describe('segment maths', () => {
    it('draws a line between each pair of sections', () => {
        expect(linesOf(segments)).toEqual([100, 300]);
    });

    it('moves a line and both sections follow', () => {
        const moved = moveLine(segments, 0, 140);

        expect(moved[0].bottom).toBe(140);
        expect(moved[1].top).toBe(140);
        expect(segments[0].bottom).toBe(100);
    });

    it('never lets a section get shorter than the minimum', () => {
        expect(moveLine(segments, 0, 5)[0].bottom).toBe(SNAP.minHeight);
        expect(moveLine(segments, 0, 299)[1].top).toBe(300 - SNAP.minHeight);
    });

    it('splits a section into the old one and a new one', () => {
        const split = splitAt(segments, 200);

        expect(split).toHaveLength(4);
        expect(split?.[1]).toMatchObject({ id: 2, top: 100, bottom: 200 });
        expect(split?.[2]).toMatchObject({
            id: null,
            splitFrom: 2,
            top: 200,
            bottom: 300,
        });
    });

    it('keeps the saved source when a new section is split again', () => {
        const twice = splitAt(splitAt(segments, 200) ?? [], 250);

        expect(twice?.[3]).toMatchObject({ id: null, splitFrom: 2, top: 250 });
    });

    it('refuses a split too close to a line', () => {
        expect(splitAt(segments, 105)).toBeNull();
    });

    it('merges into the upper section', () => {
        const merged = mergeAt(segments, 1);

        expect(merged).toHaveLength(2);
        expect(merged[1]).toMatchObject({ id: 2, top: 100, bottom: 400 });
    });

    it('builds the payload the server reads', () => {
        const payload = toPayload(splitAt(segments, 200) ?? []);

        expect(payload[2]).toEqual({
            id: null,
            split_from: 2,
            top: 200,
            bottom: 300,
        });
        expect(payload[0]).toEqual({
            id: 1,
            split_from: null,
            top: 0,
            bottom: 100,
        });
    });

    it('knows when there is something to save', () => {
        expect(isDirty(segments, segments)).toBe(false);
        expect(isDirty(segments, moveLine(segments, 0, 150))).toBe(true);
    });
});

// ──────────────────────────────────────────────
// 6. Gaps
// ──────────────────────────────────────────────
describe('gaps', () => {
    // The station missed the menu bar (0-60) and left 4 px between
    // features and footer, which is not a real miss.
    const missed = [
        { ...segments[0], top: 60 },
        { ...segments[1], bottom: 296 },
        segments[2],
    ];

    it('shows a missed area at the top and bottom but not a sliver', () => {
        const result = withGaps(missed, 500);

        expect(result.map((segment) => segment.kind ?? 'section')).toEqual([
            'gap',
            'section',
            'section',
            'section',
            'gap',
        ]);
        expect([result[0].top, result[0].bottom]).toEqual([0, 60]);
        expect([result[4].top, result[4].bottom]).toEqual([400, 500]);
    });

    it('turns a gap into an added section and back', () => {
        const gapped = withGaps(missed, 400);

        const added = addSection(gapped, 0, 7, 'Navbar');
        expect(added[0]).toMatchObject({
            kind: 'added',
            typeId: 7,
            label: 'Navbar',
        });
        expect(addSection(gapped, 1, 7, 'Navbar')).toBe(gapped);

        expect(removeSegment(added, 0)[0].kind).toBe('gap');
        expect(removedIds(removeSegment(added, 0))).toEqual([]);
    });

    it('sends added sections with their type and leaves gaps out', () => {
        const gapped = withGaps(missed, 500);
        const added = addSection(gapped, 0, 7, 'Navbar');

        const payload = toPayload(added);

        expect(payload).toHaveLength(4);
        expect(payload[0]).toEqual({
            id: null,
            split_from: null,
            section_type_id: 7,
            top: 0,
            bottom: 60,
        });
        expect(isDirty(missed, gapped)).toBe(false);
        expect(isDirty(missed, added)).toBe(true);
    });

    it('lets the section grow over a gap when merged, from either side', () => {
        const gapped = withGaps(missed, 500);

        const top = mergeAt(gapped, 0);
        expect(top[0]).toMatchObject({ id: 1, top: 0, bottom: 100 });

        const bottom = mergeAt(gapped, 3);
        expect(bottom[3]).toMatchObject({ id: 3, top: 300, bottom: 500 });
    });

    it('cuts a gap into two gaps and an added section into two of its type', () => {
        const gapped = withGaps(
            [{ ...segments[0], top: 100, bottom: 200 }],
            200,
        );

        const twoGaps = splitAt(gapped, 50);
        expect(twoGaps?.map((segment) => segment.kind)).toEqual([
            'gap',
            'gap',
            undefined,
        ]);

        const added = addSection(gapped, 0, 7, 'Navbar');
        const twoAdded = splitAt(added, 50);
        expect(toPayload(twoAdded ?? []).slice(0, 2)).toEqual([
            {
                id: null,
                split_from: null,
                section_type_id: 7,
                top: 0,
                bottom: 50,
            },
            {
                id: null,
                split_from: null,
                section_type_id: 7,
                top: 50,
                bottom: 100,
            },
        ]);
    });

    it('removes a saved section, leaving a gap and its id to delete', () => {
        const removed = removeSegment(segments, 1);

        expect(removed[1]).toMatchObject({
            kind: 'gap',
            id: null,
            removedIds: [2],
        });
        expect(removedIds(removed)).toEqual([2]);
        expect(
            toPayload(removed).map((row: { id: number | null }) => row.id),
        ).toEqual([1, 3]);

        const refilled = addSection(removed, 1, 7, 'Features');
        expect(removedIds(refilled)).toEqual([2]);
        expect(toPayload(refilled)[1]).toMatchObject({
            id: null,
            section_type_id: 7,
        });
    });

    it('joins a removed section with the gap next to it into one gap', () => {
        // Arrange - menu bar missed (0-60), then the hero is removed
        const gapped = withGaps(
            [{ ...segments[0], top: 60 }, segments[1], segments[2]],
            400,
        );

        // Act
        const removed = removeSegment(gapped, 1);

        // Assert - one gap 0-100 that remembers the hero, then features
        expect(removed).toHaveLength(3);
        expect(removed[0]).toMatchObject({ kind: 'gap', top: 0, bottom: 100 });
        expect(removedIds(removed)).toEqual([1]);

        // Removing features too makes one gap 0-300 with both ids
        const both = removeSegment(removed, 1);
        expect(both).toHaveLength(2);
        expect(both[0]).toMatchObject({ kind: 'gap', top: 0, bottom: 300 });
        expect(removedIds(both)).toEqual([1, 2]);
    });

    it('finds the gap under a point', () => {
        const gapped = withGaps([{ ...segments[0], top: 60 }], 100);

        expect(gapAt(gapped, 30)).toBe(0);
        expect(gapAt(gapped, 80)).toBe(-1);
        expect(joinGaps(gapped)).toEqual(gapped);
    });
});

// ──────────────────────────────────────────────
// Overlaps
// ──────────────────────────────────────────────
describe('overlaps', () => {
    const overlapping = [
        {
            id: 1,
            splitFrom: null,
            top: 0,
            bottom: 700,
            label: 'Hero',
            hidden: false,
        },
        {
            id: 2,
            splitFrom: null,
            top: 400,
            bottom: 1200,
            label: 'Feature highlight',
            hidden: false,
        },
    ];

    it('gives two overlapping sections one line in the middle', () => {
        const resolved = resolveOverlaps(overlapping);

        expect(resolved[0].bottom).toBe(550);
        expect(resolved[1].top).toBe(550);
        expect(linesOf(resolved)).toEqual([550]);
        expect(isDirty(overlapping, resolved)).toBe(true);
        expect(overlapping[0].bottom).toBe(700);
    });

    it('leaves a box inside another alone (a sticky header over the hero)', () => {
        const inside = [
            { ...overlapping[0], top: 0, bottom: 800 },
            { ...overlapping[1], top: 0, bottom: 120 },
        ];

        expect(resolveOverlaps(inside)).toEqual(inside);
    });

    it('moves the line into the blank band inside the old overlap', () => {
        // Blank rows 600-659 only: the gradient above has no flat rows.
        const rows = Array.from({ length: 1200 }, (_, y) => ({
            flat: y >= 600 && y < 660,
            color: [255, 255, 255],
        }));
        const snapped = snapOverlaps(
            resolveOverlaps(overlapping),
            rows,
            findBands(rows),
        );

        expect(snapped[0].bottom).toBe(630);
        expect(snapped[1].top).toBe(630);
    });

    it('keeps a line the editor already moved', () => {
        const rows = Array.from({ length: 1200 }, (_, y) => ({
            flat: y >= 600 && y < 660,
            color: [255, 255, 255],
        }));
        const moved = moveLine(resolveOverlaps(overlapping), 0, 500);

        expect(snapOverlaps(moved, rows, findBands(rows))[1].top).toBe(500);
    });
});
