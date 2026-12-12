/**
 * fix-overlaps
 *
 * Fixes the overlapping section boxes of one device of one page, using the
 * master screenshot. Two sections that overlap show the same pixels twice,
 * so they get one shared line, in the blank band nearest the middle of the
 * overlap (the same rule the station uses since PR 54). A box that sits at
 * the top of a bigger one (a navbar over the hero) is trimmed first: the
 * bigger box starts below it. A strip with content that belongs to no
 * section joins its neighbours (fillGaps). Lines that do not overlap are
 * left alone. Called by App\Services\Review\OverlapFixer
 * through Laravel Process: one JSON object on stdin, one on stdout.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. readInput() - the JSON object from stdin
 * 2. main()      - profile the master, snap overlaps, print new boxes
 * ---------------------------------------------------------
 *
 * Input:  {"file": "/abs/master.png", "cssHeight": 9000,
 *          "boxes": [{"id": 1, "type": "hero", "y": 0, "height": 700}, ...]}
 * Output: {"ok": true, "moved": 1, "boxes": [{"id": 1, "y": 0, "height": 680}, ...]}
 *         {"ok": false, "message": "..."}
 * Dependency: sharp, station/lib/snap.mjs
 */

import {
    fillGaps,
    rowProfile,
    snapBoxes,
    trimTopNested,
} from '../../station/lib/snap.mjs';

// ──────────────────────────────────────────────
// 1. readInput()
// ──────────────────────────────────────────────
async function readInput() {
    let text = '';
    for await (const chunk of process.stdin) {
        text += chunk;
    }
    return JSON.parse(text);
}

// ──────────────────────────────────────────────
// 2. main()
// ──────────────────────────────────────────────
// snapBoxes() works on the station's section shape, so each box is
// wrapped as one device ("d") of a section and unwrapped afterwards.
async function main() {
    const input = await readInput();
    const rows = await rowProfile(input.file, input.cssHeight);
    const sections = input.boxes.map((box) => ({
        id: box.id,
        section_type: box.type ?? null,
        boxes: { d: { y: box.y, height: box.height } },
    }));

    const trimmed = trimTopNested(sections, 'd');
    const moved =
        trimmed +
        snapBoxes(sections, 'd', rows, { onlyOverlaps: true }) +
        fillGaps(sections, 'd', rows);

    process.stdout.write(
        JSON.stringify({
            ok: true,
            moved,
            boxes: sections.map((section) => ({
                id: section.id,
                y: section.boxes.d.y,
                height: section.boxes.d.height,
            })),
        }),
    );
}

main().catch((error) => {
    process.stdout.write(
        JSON.stringify({
            ok: false,
            message: String(error.message ?? error).slice(0, 500),
        }),
    );
});
