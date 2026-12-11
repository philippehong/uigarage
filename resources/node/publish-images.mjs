/**
 * publish-images
 *
 * Cuts the public images of a page's sections out of its private master,
 * resizes them, adds the UI Garage watermark and writes WebP files.
 * Called by App\Services\Publishing\SectionImageBuilder through Laravel
 * Process: one JSON object on stdin, one JSON object on stdout.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. readInput()      - parse stdin
 * 2. watermarkSvg()   - corner badge and/or a faint tiled pattern, when asked
 * 3. cropOne()        - one box, one output size
 * 4. main()           - every crop, then print the result
 * ---------------------------------------------------------
 *
 * Contract: specs/001-first-real-slice/contracts/publish-images-script.md
 * Dependency: sharp (libvips), which streams huge masters in low memory.
 */

import sharp from 'sharp';

// ──────────────────────────────────────────────
// 1. readInput()
// ──────────────────────────────────────────────
async function readInput() {
    const chunks = [];
    for await (const chunk of process.stdin) {
        chunks.push(chunk);
    }
    return JSON.parse(Buffer.concat(chunks).toString('utf8'));
}

// ──────────────────────────────────────────────
// 2. watermarkSvg()
// ──────────────────────────────────────────────
// The mark is drawn at output size, so it looks the same on a 480 px
// thumbnail and a 1440 px large image. Text is escaped because it is put
// inside SVG markup.
function watermarkSvg(width, height, text, pattern, badge) {
    const safe = String(text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
    const size = Math.max(11, Math.round(width / 60));
    const padX = Math.round(size * 0.9);
    const padY = Math.round(size * 0.55);
    const boxWidth = Math.round(safe.length * size * 0.62 + padX * 2);
    const boxHeight = Math.round(size + padY * 2);
    const x = width - boxWidth - size;
    // Gallery cards show thumbnails (no pattern) in a 16:9 window from the
    // top, so their mark sits at the bottom of that window, not of the
    // whole image, or a tall section would hide it below the crop.
    const visibleHeight = pattern
        ? height
        : Math.min(height, Math.round((width * 9) / 16));
    const y = Math.max(0, visibleHeight - boxHeight - size);

    const tiles = pattern
        ? `<defs><pattern id="p" width="${size * 18}" height="${size * 9}" patternUnits="userSpaceOnUse" patternTransform="rotate(-24)">
               <text x="0" y="${size * 4}" font-family="sans-serif" font-size="${size * 1.1}" font-weight="700" fill="#ffffff" fill-opacity="0.07">${safe}</text>
               <text x="0" y="${size * 4 + 1}" font-family="sans-serif" font-size="${size * 1.1}" font-weight="700" fill="#000000" fill-opacity="0.05">${safe}</text>
           </pattern></defs>
           <rect width="100%" height="100%" fill="url(#p)"/>`
        : '';

    const mark = badge
        ? `<rect x="${x}" y="${y}" width="${boxWidth}" height="${boxHeight}" rx="${boxHeight / 2}" fill="#16150f" fill-opacity="0.72"/>
        <text x="${x + boxWidth / 2}" y="${y + boxHeight / 2}" dominant-baseline="central" text-anchor="middle"
              font-family="sans-serif" font-size="${size}" font-weight="600" fill="#ffda18">${safe}</text>`
        : '';

    return Buffer.from(`<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}">
        ${tiles}
        ${mark}
    </svg>`);
}

// ──────────────────────────────────────────────
// 3. cropOne()
// ──────────────────────────────────────────────
// The box is in CSS px, the master in device px, so everything is
// multiplied by the density, then clamped so a box touching the edge
// never asks for pixels outside the image.
async function cropOne(master, meta, density, box, output, watermark) {
    const left = Math.min(
        Math.max(0, Math.round(box.x * density)),
        meta.width - 1,
    );
    const top = Math.min(
        Math.max(0, Math.round(box.y * density)),
        meta.height - 1,
    );
    const width = Math.max(
        1,
        Math.min(Math.round(box.width * density), meta.width - left),
    );
    const height = Math.max(
        1,
        Math.min(Math.round(box.height * density), meta.height - top),
    );

    // Never upscale: a narrow crop keeps its own width.
    const targetWidth = Math.min(output.width, width);
    const targetHeight = Math.max(
        1,
        Math.round((height * targetWidth) / width),
    );

    const resized = await sharp(master, { limitInputPixels: false })
        .extract({ left, top, width, height })
        .resize({ width: targetWidth })
        .toBuffer();

    // `badge` defaults to true so older callers keep the corner mark.
    // Spec 004 sends badge:false and pattern:false: a clean image.
    const badge = output.badge !== false;
    const image = sharp(resized);
    if (badge || output.pattern) {
        image.composite([
            {
                input: watermarkSvg(
                    targetWidth,
                    targetHeight,
                    watermark,
                    output.pattern,
                    badge,
                ),
            },
        ]);
    }

    await image.webp({ quality: 85 }).toFile(output.path);

    return { width: targetWidth, height: targetHeight };
}

// ──────────────────────────────────────────────
// 4. main()
// ──────────────────────────────────────────────
async function main() {
    const input = await readInput();
    const meta = await sharp(input.master, {
        limitInputPixels: false,
    }).metadata();
    const results = [];

    for (const crop of input.crops) {
        for (const output of crop.outputs) {
            const size = await cropOne(
                input.master,
                meta,
                input.density,
                crop.box,
                output,
                input.watermark ?? 'UI Garage',
            );
            results.push({
                key: crop.key,
                name: output.name,
                path: output.path,
                ...size,
            });
        }
    }

    process.stdout.write(JSON.stringify({ outputs: results }));
}

main().catch((error) => {
    process.stdout.write(
        JSON.stringify({ error: String(error?.message ?? error) }),
    );
    process.exit(1);
});
