/**
 * cut-editor
 *
 * The cut line editor on the Filament review screen (spec 007). It shows
 * the lines between sections on one device's master image. The editor
 * drags a line to move a cut, clicks inside a section to split it, or
 * removes a line to merge two sections. Lines snap to blank bands found
 * in the master's own pixels, using the station's rule (station/lib/snap.mjs).
 * Areas no section covers (a menu bar the station missed) show as gaps,
 * and "Add section" turns a gap into a new section of a chosen type.
 * "Remove" turns any section into a gap: deleted, its area left uncovered.
 *
 * Loaded by Filament as an Alpine component (x-load), so this file has no
 * imports. The maths is in named exports, tested by cut-editor.test.ts.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. SNAP           - thresholds, the same as the station's
 * 2. profileRows()  - flat or not, and colour, per CSS px row
 * 3. findBands()    - runs of flat rows
 * 4. snapLine()     - the best line near a y, or the y itself
 * 5. Segment maths  - linesOf(), moveLine(), splitAt(), mergeAt()
 * 5b. Gaps          - withGaps(), joinGaps(), gapAt(), addSection(),
 *                     removeSegment(), removedIds()
 * 5c. Overlaps      - resolveOverlaps(), snapOverlaps()
 * 6. toPayload()    - the list ReviewPage::saveCuts() receives
 * 7. cutEditor()    - the Alpine component
 * ---------------------------------------------------------
 *
 * Used by: resources/views/filament/review/master-preview.blade.php
 * Server side: App\Services\Review\SectionCutService
 */

// ──────────────────────────────────────────────
// 1. SNAP
// ──────────────────────────────────────────────
// All distances are CSS px. minHeight must match SectionCutService.
export const SNAP = {
    profileWidth: 360,
    flatRange: 10,
    minBandPx: 6,
    edgeJump: 24,
    snapPx: 24,
    minHeight: 20,
};

// ──────────────────────────────────────────────
// 2. profileRows()
// ──────────────────────────────────────────────
// data is RGBA pixels of the master shrunk to SNAP.profileWidth across
// and one row per CSS px. 4% is skipped at each side, because page edges
// often have another shade (a scroll bar, a side border).
export function profileRows(data, width, height) {
    const left = Math.floor(width * 0.04);
    const right = Math.ceil(width * 0.96);
    const rows = [];

    for (let y = 0; y < height; y++) {
        const min = [255, 255, 255];
        const max = [0, 0, 0];
        const sum = [0, 0, 0];
        for (let x = left; x < right; x++) {
            const offset = (y * width + x) * 4;
            for (let channel = 0; channel < 3; channel++) {
                const value = data[offset + channel];
                if (value < min[channel]) min[channel] = value;
                if (value > max[channel]) max[channel] = value;
                sum[channel] += value;
            }
        }
        rows.push({
            flat: max.every(
                (value, channel) => value - min[channel] <= SNAP.flatRange,
            ),
            color: sum.map((total) => total / (right - left)),
        });
    }

    return rows;
}

// ──────────────────────────────────────────────
// 3. findBands()
// ──────────────────────────────────────────────
// A band is a run of at least minBandPx flat rows: blank space between
// two blocks. top and bottom are both inside the band.
export function findBands(rows) {
    const bands = [];
    let start = null;

    for (let row = 0; row <= rows.length; row++) {
        const flat = row < rows.length && rows[row].flat;
        if (flat && start === null) start = row;
        if (!flat && start !== null) {
            if (row - start >= SNAP.minBandPx)
                bands.push({ top: start, bottom: row - 1 });
            start = null;
        }
    }

    return bands;
}

// ──────────────────────────────────────────────
// 4. snapLine()
// ──────────────────────────────────────────────
// The closest band within snapPx wins. Inside it, a colour change that
// holds steady on both sides is the visible edge between two sections, so
// the line goes there. Otherwise it goes to the middle of the band, so
// both sections keep half the space. No band near, or the snap would
// jump too far: y stays as it is.
const colorGap = (a, b) =>
    Math.abs(a[0] - b[0]) + Math.abs(a[1] - b[1]) + Math.abs(a[2] - b[2]);

export function snapLine(y, rows, bands) {
    const distance = (band) =>
        y >= band.top && y <= band.bottom
            ? 0
            : Math.min(Math.abs(y - band.top), Math.abs(y - band.bottom));
    const near = bands
        .filter((band) => distance(band) <= SNAP.snapPx)
        .sort((a, b) => distance(a) - distance(b));
    if (near.length === 0) return y;

    const band = near[0];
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

    // Inside a big flat area (a solid hero background) the edge or middle
    // can be far away. A snap that jumps more than snapPx feels like the
    // line runs off, so the pointer wins then.
    const target = edge ?? Math.round((band.top + band.bottom + 1) / 2);
    return Math.abs(target - y) <= SNAP.snapPx ? target : y;
}

// ──────────────────────────────────────────────
// 5. Segment maths
// ──────────────────────────────────────────────
// A segment is one section on this device: { id, splitFrom, top, bottom,
// label, hidden, kind, typeId }. id is null for a section made by a split;
// splitFrom then names the saved section it came from. kind is 'section'
// (or missing) for those, 'gap' for an area no section covers, and 'added'
// for a section the editor drew over a gap, with typeId as its type. Every
// function returns a new list and never changes the one it gets, so
// Cancel can go back.
const kindOf = (segment) => segment.kind ?? 'section';

// Line i sits between segment i and i + 1. Station boxes can leave a small
// gap or overlap, so the line is drawn in the middle until it is moved.
export function linesOf(segments) {
    return segments
        .slice(0, -1)
        .map((segment, index) =>
            Math.round((segment.bottom + segments[index + 1].top) / 2),
        );
}

export function moveLine(segments, index, y) {
    const upper = segments[index];
    const lower = segments[index + 1];
    if (!upper || !lower) return segments;

    const clamped = Math.round(
        Math.min(
            Math.max(y, upper.top + SNAP.minHeight),
            lower.bottom - SNAP.minHeight,
        ),
    );

    return segments.map((segment, position) => {
        if (position === index) return { ...segment, bottom: clamped };
        if (position === index + 1) return { ...segment, top: clamped };
        return segment;
    });
}

// null when y is too close to an edge to leave two real sections.
export function splitAt(segments, y) {
    const cut = Math.round(y);
    const index = segments.findIndex(
        (segment) =>
            cut - segment.top >= SNAP.minHeight &&
            segment.bottom - cut >= SNAP.minHeight,
    );
    if (index === -1) return null;

    // A cut in a gap gives two gaps, and a cut in an added section gives
    // two added sections of the same type: only saved sections have an id
    // to split from.
    const source = segments[index];
    const kind = kindOf(source);
    const added =
        kind === 'section'
            ? {
                  id: null,
                  splitFrom: source.id ?? source.splitFrom,
                  top: cut,
                  bottom: source.bottom,
                  label: 'New section',
                  hidden: false,
              }
            : { ...source, top: cut };

    return [
        ...segments.slice(0, index),
        { ...source, bottom: cut },
        added,
        ...segments.slice(index + 1),
    ];
}

// The upper section is kept and grows down over the lower one. A gap is
// never kept over a section: the section grows over the gap instead, so
// "x" on a gap's edge stretches the section next to it.
export function mergeAt(segments, index) {
    const upper = segments[index];
    const lower = segments[index + 1];
    if (!upper || !lower) return segments;

    const keepLower = kindOf(upper) === 'gap' && kindOf(lower) !== 'gap';
    const kept = keepLower
        ? { ...lower, top: upper.top }
        : { ...upper, bottom: lower.bottom };

    return joinGaps([
        ...segments.slice(0, index),
        kept,
        ...segments.slice(index + 2),
    ]);
}

// ──────────────────────────────────────────────
// 5b. Gaps
// ──────────────────────────────────────────────
// Station boxes can leave a few px between sections; that is not a missed
// area, so only a gap tall enough to be a section shows. The page top and
// bottom count too: a menu bar above the first section is the usual miss.
export function withGaps(segments, pageHeight) {
    const gap = (top, bottom) => ({
        id: null,
        splitFrom: null,
        top,
        bottom,
        label: 'Not in any section',
        hidden: false,
        kind: 'gap',
    });
    const result = [];
    let covered = 0;

    for (const segment of segments) {
        if (segment.top - covered >= SNAP.minHeight)
            result.push(gap(covered, segment.top));
        result.push(segment);
        covered = Math.max(covered, segment.bottom);
    }
    if (pageHeight - covered >= SNAP.minHeight)
        result.push(gap(covered, pageHeight));

    return result;
}

// Two gaps next to each other (a section removed beside a gap) are one
// uncovered area. Kept apart, their labels stacked on top of each other
// with a cut line over the buttons, and nothing could be clicked.
export function joinGaps(segments) {
    const result = [];

    for (const segment of segments) {
        const previous = result[result.length - 1];
        if (
            previous &&
            kindOf(previous) === 'gap' &&
            kindOf(segment) === 'gap'
        ) {
            result[result.length - 1] = {
                ...previous,
                bottom: segment.bottom,
                removedIds: [
                    ...(previous.removedIds ?? []),
                    ...(segment.removedIds ?? []),
                ],
            };
            continue;
        }
        result.push(segment);
    }

    return result;
}

// ──────────────────────────────────────────────
// 5c. Overlaps
// ──────────────────────────────────────────────
// Older captures can hold two boxes that overlap (a card pulled up into
// the hero). Drawn as they are, the lower label floated over the upper
// section's text, and the line sat at a midpoint nobody chose. They are
// shown with one shared line in the middle of the overlap, and the
// original overlap is kept, so snapOverlaps() can move the line into a
// blank band once the pixels are read. A box inside another (a sticky
// header over the hero) is left alone. Saving keeps the fix.
export function resolveOverlaps(segments) {
    const result = segments.map((segment) => ({ ...segment }));

    for (let index = 1; index < result.length; index++) {
        const upper = result[index - 1];
        const lower = result[index];
        if (kindOf(upper) === 'gap' || kindOf(lower) === 'gap') continue;
        if (lower.top >= upper.bottom) continue;
        if (lower.top <= upper.top || lower.bottom <= upper.bottom) continue;

        const line = Math.round((upper.bottom + lower.top) / 2);
        lower.overlap = { top: lower.top, bottom: upper.bottom, line };
        upper.bottom = line;
        lower.top = line;
    }

    return result;
}

// Moves each evened-out line into the blank band closest to the middle of
// its old overlap, keeping SNAP.minHeight on both sides.
export function snapOverlaps(segments, rows, bands) {
    if (!rows || rows.length === 0) return segments;

    return segments
        .map((segment, index) => {
            // A line the editor already moved is theirs: leave it.
            if (
                !segment.overlap ||
                index === 0 ||
                segment.top !== segment.overlap.line
            )
                return segment;
            const upper = segments[index - 1];
            const lo = Math.max(
                segment.overlap.top,
                upper.top + SNAP.minHeight,
            );
            const hi = Math.min(
                segment.overlap.bottom,
                segment.bottom - SNAP.minHeight,
            );
            const inside = bands
                .filter((band) => band.bottom >= lo && band.top <= hi)
                .map((band) => ({
                    top: Math.max(band.top, lo),
                    bottom: Math.min(band.bottom, hi),
                }));
            if (inside.length === 0) return segment;

            const middle = (lo + hi) / 2;
            const distance = (band) =>
                middle >= band.top && middle <= band.bottom
                    ? 0
                    : Math.min(
                          Math.abs(middle - band.top),
                          Math.abs(middle - band.bottom),
                      );
            const band = inside.sort((a, b) => distance(a) - distance(b))[0];
            const y = Math.round((band.top + band.bottom + 1) / 2);

            return { ...segment, top: y, snappedOverlap: true };
        })
        .map((segment, index, list) =>
            list[index + 1]?.snappedOverlap
                ? { ...segment, bottom: list[index + 1].top }
                : segment,
        );
}

// The index of the gap under y, or -1. A click in a gap adds a section
// there instead of cutting it.
export function gapAt(segments, y) {
    return segments.findIndex(
        (segment) =>
            kindOf(segment) === 'gap' && y >= segment.top && y < segment.bottom,
    );
}

export function addSection(segments, index, typeId, label) {
    if (kindOf(segments[index] ?? {}) !== 'gap') return segments;

    return segments.map((segment, position) =>
        position === index
            ? { ...segment, kind: 'added', typeId, label }
            : segment,
    );
}

// Remove: any section becomes a gap. A saved one adds its id to
// removedIds, so the server knows it was deleted on purpose and not lost.
// An added section simply goes back to being a gap. Gaps next to it join.
export function removeSegment(segments, index) {
    const segment = segments[index];
    if (!segment || kindOf(segment) === 'gap') return segments;

    return joinGaps(
        segments.map((item, position) =>
            position === index
                ? {
                      ...item,
                      id: null,
                      splitFrom: null,
                      kind: 'gap',
                      typeId: null,
                      label: 'Not in any section',
                      removedIds: [
                          ...(item.removedIds ?? []),
                          ...(item.id ? [item.id] : []),
                      ],
                  }
                : item,
        ),
    );
}

// Saved sections the editor removed. A removed area that got a new
// section added over it still counts: the new one has its own row.
export function removedIds(segments) {
    return segments
        .filter((segment) => kindOf(segment) !== 'section')
        .flatMap((segment) => segment.removedIds ?? []);
}

// ──────────────────────────────────────────────
// 6. toPayload()
// ──────────────────────────────────────────────
// Gaps are not sections, so they are left out. An added section has no
// id and no source: it carries its type instead.
export function toPayload(segments) {
    return segments
        .filter((segment) => kindOf(segment) !== 'gap')
        .map((segment) =>
            kindOf(segment) === 'added'
                ? {
                      id: null,
                      split_from: null,
                      section_type_id: segment.typeId,
                      top: Math.round(segment.top),
                      bottom: Math.round(segment.bottom),
                  }
                : {
                      id: segment.id,
                      split_from:
                          segment.id === null ? segment.splitFrom : null,
                      top: Math.round(segment.top),
                      bottom: Math.round(segment.bottom),
                  },
        );
}

export function isDirty(original, segments) {
    return (
        JSON.stringify(toPayload(original)) !==
        JSON.stringify(toPayload(segments))
    );
}

// ──────────────────────────────────────────────
// 7. cutEditor()
// ──────────────────────────────────────────────
// config: { device, src, cssWidth, cssHeight, segments, types,
// navbarTypeId, footerTypeId }. types is [{ id, name, group }]. The component
// lives inside the review form, so $wire is the ReviewPage component.
export default function cutEditor(config) {
    return {
        editing: false,
        saving: false,
        original: config.segments,
        segments: config.segments,
        rows: null,
        bands: [],
        dragging: null,
        guide: null,
        snapStatus: 'Snapping to blank space is loading.',
        // How many overlapping section pairs start() evened out.
        overlaps: 0,

        get lines() {
            return linesOf(this.segments);
        },

        get dirty() {
            return isDirty(this.original, this.segments);
        },

        start() {
            this.editing = true;
            const resolved = resolveOverlaps(this.original);
            this.overlaps = resolved.filter(
                (segment) => segment.overlap,
            ).length;
            this.segments = withGaps(
                this.rows && this.rows.length
                    ? snapOverlaps(resolved, this.rows, this.bands)
                    : resolved,
                config.cssHeight,
            );
            if (this.rows === null) this.loadProfile();
        },

        isGap(segment) {
            return kindOf(segment) === 'gap';
        },

        // Section numbers skip gaps, so they match the cards.
        number(index) {
            return this.segments
                .slice(0, index + 1)
                .filter((segment) => kindOf(segment) !== 'gap').length;
        },

        isAdded(segment) {
            return kindOf(segment) === 'added';
        },

        get types() {
            return config.types ?? [];
        },

        typeName(typeId) {
            return (
                this.types.find((type) => type.id === Number(typeId))?.name ??
                'New section'
            );
        },

        // A miss at the very top is nearly always the menu bar, and at the
        // very bottom the footer, so those start with that type. Anywhere
        // else the editor picks one before saving.
        add(index) {
            const gap = this.segments[index];
            const typeId =
                gap?.top === 0
                    ? (config.navbarTypeId ?? null)
                    : gap?.bottom === config.cssHeight
                      ? (config.footerTypeId ?? null)
                      : null;
            this.segments = addSection(
                this.segments,
                index,
                typeId,
                typeId === null ? 'Pick a type' : this.typeName(typeId),
            );
        },

        get missingType() {
            return this.segments.some(
                (segment) => kindOf(segment) === 'added' && !segment.typeId,
            );
        },

        setType(index, typeId) {
            this.segments = this.segments.map((segment, position) =>
                position === index
                    ? {
                          ...segment,
                          typeId: Number(typeId),
                          label: this.typeName(typeId),
                      }
                    : segment,
            );
        },

        remove(index) {
            this.guide = null;
            this.segments = removeSegment(this.segments, index);
        },

        cancel() {
            this.segments = this.original;
            this.editing = false;
            this.guide = null;
        },

        // Reads the master once, shrunk to one row per CSS px. Any failure
        // (a page too tall for a canvas, a decode error) only turns
        // snapping off: editing still works.
        loadProfile() {
            this.rows = [];
            const image = new Image();
            image.onload = () => {
                try {
                    const canvas = document.createElement('canvas');
                    canvas.width = SNAP.profileWidth;
                    canvas.height = config.cssHeight;
                    const context = canvas.getContext('2d', {
                        willReadFrequently: true,
                    });
                    context.drawImage(
                        image,
                        0,
                        0,
                        SNAP.profileWidth,
                        config.cssHeight,
                    );
                    const pixels = context.getImageData(
                        0,
                        0,
                        SNAP.profileWidth,
                        config.cssHeight,
                    ).data;
                    this.rows = profileRows(
                        pixels,
                        SNAP.profileWidth,
                        config.cssHeight,
                    );
                    this.bands = findBands(this.rows);
                    // Overlaps evened out before the pixels were read now
                    // snap into blank space, unless a line was moved.
                    if (this.editing) {
                        this.segments = snapOverlaps(
                            this.segments,
                            this.rows,
                            this.bands,
                        );
                    }
                    this.snapStatus =
                        'Lines snap to blank space. Hold Alt to place them freely.';
                } catch {
                    this.snapStatus = 'Snapping is off for this page.';
                }
            };
            image.onerror = () => {
                this.snapStatus = 'Snapping is off for this page.';
            };
            image.src = config.src;
        },

        // Pointer position in CSS px of the page, whatever the preview size.
        pageY(event) {
            const rect = this.$refs.stage.getBoundingClientRect();
            return (
                ((event.clientY - rect.top) / rect.height) * config.cssHeight
            );
        },

        snapped(y, event) {
            if (event?.altKey || !this.rows?.length) return Math.round(y);
            return snapLine(Math.round(y), this.rows, this.bands);
        },

        percent(y) {
            return `${(y / config.cssHeight) * 100}%`;
        },

        grab(index, event) {
            event.preventDefault();
            this.dragging = index;
            event.target.setPointerCapture?.(event.pointerId);
        },

        drag(event) {
            const y = this.pageY(event);
            if (this.dragging !== null) {
                this.segments = moveLine(
                    this.segments,
                    this.dragging,
                    this.snapped(y, event),
                );
                return;
            }
            // No cut guide over a gap: a click there adds a section.
            this.guide =
                gapAt(this.segments, y) === -1 ? this.cutPoint(y, event) : null;
        },

        drop() {
            this.dragging = null;
        },

        // Where a click at y would cut: the snapped point, or the pointer
        // itself when snapping lands too close to an existing line (the
        // nearest blank space is often the cut that is already there).
        // null when neither leaves two real sections.
        cutPoint(y, event) {
            const snapped = this.snapped(y, event);
            if (splitAt(this.segments, snapped)) return snapped;
            return splitAt(this.segments, y) ? Math.round(y) : null;
        },

        // A click on the image (not on a line) adds a cut there. In a
        // striped gap it adds a section over the gap instead.
        split(event) {
            if (this.dragging !== null) return;
            const gap = gapAt(this.segments, this.pageY(event));
            if (gap !== -1) {
                this.add(gap);
                return;
            }
            const cut = this.cutPoint(this.pageY(event), event);
            if (cut !== null) this.segments = splitAt(this.segments, cut);
        },

        merge(index) {
            this.segments = mergeAt(this.segments, index);
        },

        nudge(index, step) {
            this.segments = moveLine(
                this.segments,
                index,
                this.lines[index] + step,
            );
        },

        async save() {
            if (!this.dirty || this.saving || this.missingType) return;
            this.saving = true;
            try {
                const saved = await this.$wire.saveCuts(
                    config.device,
                    toPayload(this.segments),
                    removedIds(this.segments),
                );
                if (saved) {
                    this.original = this.segments.filter(
                        (segment) => kindOf(segment) !== 'gap',
                    );
                    this.editing = false;
                }
            } finally {
                this.saving = false;
            }
        },
    };
}
