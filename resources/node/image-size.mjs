/**
 * image-size
 *
 * Works out the output size of one published image. AVIF (like WebP)
 * cannot store an image taller or wider than 16,383 px, so a very tall
 * section, such as a long pricing comparison table, is scaled down to
 * fit instead of failing the whole publish.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. MAX_SIDE      - the format limit, in px
 * 2. outputSize()  - width and height of the picture, footer bar left room
 * ---------------------------------------------------------
 *
 * Used by: resources/node/publish-images.mjs
 * Tests: resources/node/image-size.test.mjs
 */

// ──────────────────────────────────────────────
// 1. MAX_SIDE
// ──────────────────────────────────────────────
export const MAX_SIDE = 16383;

// ──────────────────────────────────────────────
// 2. outputSize()
// ──────────────────────────────────────────────
// cropWidth and cropHeight are the cut in master pixels. wantedWidth is
// the size asked for (480 thumb, 1440 large). We never upscale, so a
// narrow crop keeps its own width. barFor(width) is the height of the
// footer bar added below, so the picture plus the bar stay under the
// limit. Example: a 2880 x 40000 crop asked at 1440 would be 20000 tall,
// so it comes out about 1158 x 16083 plus a 29 px bar.
export function outputSize(
    cropWidth,
    cropHeight,
    wantedWidth,
    barFor = () => 0,
) {
    let width = Math.min(wantedWidth, cropWidth);
    let height = Math.max(1, Math.round((cropHeight * width) / cropWidth));

    if (height + barFor(width) > MAX_SIDE) {
        height = MAX_SIDE - barFor(width);
        width = Math.max(1, Math.floor((cropWidth * height) / cropHeight));
        height = Math.max(1, Math.round((cropHeight * width) / cropWidth));
    }

    return { width, height };
}
