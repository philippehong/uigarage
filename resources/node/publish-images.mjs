/**
 * publish-images
 *
 * Cuts the public images of a page's sections out of its private master,
 * resizes them, adds a footer bar to take-away images and writes AVIF
 * (smaller files than WebP at the same quality).
 * Called by App\Services\Publishing\SectionImageBuilder through Laravel
 * Process: one JSON object on stdin, one JSON object on stdout.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. readInput()      - parse stdin
 * 2. footerSvg()      - the bar added below take-away images
 * 3. cropOne()        - one box, one output size
 * 4. main()           - every crop, then print the result
 * ---------------------------------------------------------
 *
 * Contract: specs/001-first-real-slice/contracts/publish-images-script.md
 * Dependency: sharp (libvips), which streams huge masters in low memory.
 */

import sharp from 'sharp';
import { outputSize } from './image-size.mjs';

// AVIF quality 60 looks like WebP 85 in about a third fewer bytes
// (GitHub pricing, 2026-12-11: 3.4 MB against 5.2 MB). effort 4
// is the default speed/size balance.
const AVIF = { quality: 60, effort: 4 };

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
// 2. footerSvg()
// ──────────────────────────────────────────────
// Images shown on the site carry no mark. Images people take away (Copy
// to AI, download) get a slim dark bar added below the picture, so the
// design itself is never covered. The bar is drawn at output size, so it
// reads the same at any width. Text is escaped for the SVG markup.
export function footerHeight(width) {
    return Math.max(28, Math.round(width / 40));
}

function footerSvg(width, text) {
    const safe = String(text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
    const height = footerHeight(width);
    const size = Math.round(height * 0.42);

    return Buffer.from(`<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}">
        <rect width="100%" height="100%" fill="#16150f"/>
        <text x="${Math.round(height * 0.5)}" y="${height / 2}" dominant-baseline="central"
              font-family="sans-serif" font-size="${size}" font-weight="600" fill="#ffda18">${safe}</text>
    </svg>`);
}

// ──────────────────────────────────────────────
// 3. cropOne()
// ──────────────────────────────────────────────
// The box is in CSS px, the master in device px, so everything is
// multiplied by the density, then clamped so a box touching the edge
// never asks for pixels outside the image.
async function cropOne(master, meta, density, box, output, footer) {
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

    // Never upscale, and keep picture plus footer bar under the AVIF
    // 16,383 px limit (outputSize scales very tall crops down).
    const { width: targetWidth, height: targetHeight } = outputSize(
        width,
        height,
        output.width,
        output.mark === 'footer' ? footerHeight : () => 0,
    );

    const resized = await sharp(master, { limitInputPixels: false })
        .extract({ left, top, width, height })
        .resize({ width: targetWidth, height: targetHeight, fit: 'fill' })
        .toBuffer();

    // "footer" grows the canvas downwards and draws the bar there.
    // Anything else ("none") writes the crop as it is.
    if (output.mark === 'footer') {
        const bar = footerHeight(targetWidth);
        await sharp(resized)
            .extend({ bottom: bar, background: '#16150f' })
            .composite([
                {
                    input: footerSvg(targetWidth, footer),
                    top: targetHeight,
                    left: 0,
                },
            ])
            .avif(AVIF)
            .toFile(output.path);

        return { width: targetWidth, height: targetHeight + bar };
    }

    await sharp(resized).avif(AVIF).toFile(output.path);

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
                input.footer ?? input.watermark ?? 'UI Garage',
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
