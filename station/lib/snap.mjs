/**
 * snap
 *
 * Moves the line between two sections into the empty space between them,
 * using the pixels of the master image. A section box comes from its DOM
 * element, but the space between two sections often sits outside both
 * elements, so crops look tight or leave a strip that belongs to nobody.
 * Near each boundary we look for a band of blank rows (one flat colour
 * across the row). If the background colour changes inside the band, the
 * line goes exactly there, because that is the visible edge. Otherwise it
 * goes to the middle of the band, so both sections keep half the space.
 * With no blank band nearby, the DOM boxes are kept as they are.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. SNAP           - search distance and thresholds
 * 2. rowProfile()   - per CSS px row of a master: flat or not, and its colour
 * 3. findCut()      - the best line near a DOM boundary, or null
 * 4. snapBoxes()    - moves the boxes of one device in place, returns moves
 *                      (onlyOverlaps: fix overlapping pairs and nothing else)
 * 5. trimTopNested() - a box that starts at the top of a bigger one (a
 *                      navbar over the hero): the bigger one starts below it
 * ---------------------------------------------------------
 *
 * Used by: station/capture.mjs (after buildSections, once per device) and
 *          resources/node/fix-overlaps.mjs (overlap backfill)
 * Tests: station/lib/snap.test.mjs
 */

import sharp from 'sharp';

// ──────────────────────────────────────────────
// 1. SNAP
// ──────────────────────────────────────────────
// All distances are CSS px. keepPx stops a line from moving so close to
// another one that a section would become a sliver.
export const SNAP = {
    searchPx: 160,
    minBandPx: 6,
    flatRange: 10,
    edgeJump: 24,
    keepPx: 40,
    maxOverlapPx: 8,
    maxGapPx: 160,
};

// ──────────────────────────────────────────────
// 2. rowProfile()
// ──────────────────────────────────────────────
// The master is shrunk to one row per CSS px and 360 px across, which is
// enough to tell a blank row from content and fast on 16,000 px pages.
// 4% is skipped at each side because page edges often have another shade.
export async function rowProfile(file, cssHeight) {
    const width = 360;
    const { data, info } = await sharp(file, { limitInputPixels: false })
        .resize({ width, height: cssHeight, fit: 'fill' })
        .removeAlpha()
        .raw()
        .toBuffer({ resolveWithObject: true });

    const left = Math.floor(width * 0.04);
    const right = Math.ceil(width * 0.96);
    const rows = [];

    for (let y = 0; y < info.height; y++) {
        const min = [255, 255, 255];
        const max = [0, 0, 0];
        const sum = [0, 0, 0];
        for (let x = left; x < right; x++) {
            const offset = (y * width + x) * 3;
            for (let channel = 0; channel < 3; channel++) {
                const value = data[offset + channel];
                min[channel] = Math.min(min[channel], value);
                max[channel] = Math.max(max[channel], value);
                sum[channel] += value;
            }
        }
        rows[y] = {
            flat: max.every(
                (value, channel) => value - min[channel] <= SNAP.flatRange,
            ),
            color: sum.map((total) => total / (right - left)),
        };
    }

    return rows;
}

// ──────────────────────────────────────────────
// 3. findCut()
// ──────────────────────────────────────────────
// Bands are runs of flat rows between lo and hi. The band closest to the
// DOM boundary y wins. A colour change inside it only counts as an edge
// when the colour holds steady for minBandPx rows on both sides, so a thin
// border line under a card is not taken for the edge of the section.
const colorGap = (a, b) =>
    Math.abs(a[0] - b[0]) + Math.abs(a[1] - b[1]) + Math.abs(a[2] - b[2]);

export function findCut(rows, y, lo, hi) {
    const bands = [];
    let start = null;
    for (let row = lo; row <= hi + 1; row++) {
        const flat = row <= hi && rows[row]?.flat;
        if (flat && start === null) start = row;
        if (!flat && start !== null) {
            if (row - start >= SNAP.minBandPx) {
                bands.push({ top: start, bottom: row - 1 });
            }
            start = null;
        }
    }
    if (bands.length === 0) return null;

    const distance = (band) =>
        y >= band.top && y <= band.bottom
            ? 0
            : Math.min(Math.abs(y - band.top), Math.abs(y - band.bottom));
    const band = bands.sort((a, b) => distance(a) - distance(b))[0];

    const steady = (from, to, reference) => {
        if (from < band.top || to > band.bottom) return false;
        for (let row = from; row <= to; row++) {
            if (colorGap(rows[row].color, reference) >= SNAP.edgeJump / 3)
                return false;
        }
        return true;
    };

    let edge = null;
    for (let row = band.top + 1; row <= band.bottom; row++) {
        const isEdge =
            colorGap(rows[row].color, rows[row - 1].color) >= SNAP.edgeJump &&
            steady(row - SNAP.minBandPx, row - 1, rows[row - 1].color) &&
            steady(row, row + SNAP.minBandPx - 1, rows[row].color);
        if (isEdge && (edge === null || Math.abs(row - y) < Math.abs(edge - y)))
            edge = row;
    }

    if (edge !== null) return { y: edge, how: 'edge' };
    return { y: Math.round((band.top + band.bottom + 1) / 2), how: 'middle' };
}

// ──────────────────────────────────────────────
// 4. snapBoxes()
// ──────────────────────────────────────────────
// `sections` is the list from buildSections(); only boxes of `device` are
// changed. Pairs of sections next to each other on that device share one
// line: the upper box ends where the lower one starts. A box that sits
// inside another (a sticky header over the hero) is left alone, and so are
// pairs far apart: on tablet and mobile some blocks are not found again,
// and the sections around that hole are not neighbours.
// A partial overlap (a card pulled up into the hero with a negative
// margin, a gradient that runs past its block) would show the same pixels
// in two sections, so it always gets one line: in the blank band nearest
// the middle of the overlap, or the middle itself when there is none.
// onlyOverlaps leaves every other pair alone: the overlap backfill
// (resources/node/fix-overlaps.mjs) must not move lines that were fine.
export function snapBoxes(
    sections,
    device,
    rows,
    { onlyOverlaps = false } = {},
) {
    const placed = sections
        .filter((section) => section.boxes[device])
        .sort((a, b) => a.boxes[device].y - b.boxes[device].y);
    let moved = 0;

    for (let index = 1; index < placed.length; index++) {
        const upper = placed[index - 1].boxes[device];
        const lower = placed[index].boxes[device];
        const upperBottom = upper.y + upper.height;
        const lowerBottom = lower.y + lower.height;
        const overlap = upperBottom - lower.y;
        const partial =
            overlap > SNAP.maxOverlapPx &&
            lower.y >= upper.y + SNAP.keepPx &&
            lowerBottom >= upperBottom + SNAP.keepPx;
        if (overlap > SNAP.maxOverlapPx && !partial) continue;
        if (onlyOverlaps && !partial) continue;
        if (lower.y - upperBottom > SNAP.maxGapPx) continue;

        const near = Math.min(upperBottom, lower.y);
        const far = Math.max(upperBottom, lower.y);
        const lo = Math.max(upper.y + SNAP.keepPx, near - SNAP.searchPx, 0);
        const hi = Math.min(
            lowerBottom - SNAP.keepPx,
            far + SNAP.searchPx,
            rows.length - 1,
        );
        if (lo >= hi) continue;

        const middle = Math.round((upperBottom + lower.y) / 2);
        const found =
            findCut(rows, partial ? middle : lower.y, lo, hi) ??
            (partial ? { y: middle, how: 'overlap' } : null);
        if (!found) continue;

        upper.height = found.y - upper.y;
        lower.height = lowerBottom - found.y;
        lower.y = found.y;
        moved++;
    }

    return moved;
}

// ──────────────────────────────────────────────
// 5. trimTopNested()
// ──────────────────────────────────────────────
// A navbar that floats over the hero image is inside the hero's element,
// so both boxes start at y 0 and the hero repeats the navbar. snapBoxes()
// leaves boxes inside each other alone, so this runs first: when one box
// starts within maxOverlapPx of a bigger one and ends at least keepPx
// before it, the bigger box starts where the smaller one ends.
// Example: navbar {y 0, h 92} and hero {y 0, h 957} give hero {y 92, h 865}.
// Needs no pixels. Returns how many boxes were trimmed.
export function trimTopNested(sections, device) {
    const placed = sections
        .map((section) => section.boxes[device])
        .filter(Boolean)
        .sort((a, b) => a.y - b.y || a.height - b.height);
    let trimmed = 0;

    for (let i = 0; i < placed.length; i++) {
        for (let j = i + 1; j < placed.length; j++) {
            const small = placed[i];
            const big = placed[j];
            if (Math.abs(big.y - small.y) > SNAP.maxOverlapPx) continue;
            const smallBottom = small.y + small.height;
            const bigBottom = big.y + big.height;
            if (smallBottom > bigBottom - SNAP.keepPx) continue;

            big.y = smallBottom;
            big.height = bigBottom - smallBottom;
            trimmed++;
        }
    }

    return trimmed;
}
