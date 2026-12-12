/**
 * full-page-image
 *
 * Builds one PNG of a whole captured page from its public tiles. A page
 * is stored as 3,000 CSS px bands (tiles), so the download stitches them
 * back together on a canvas in the browser. No new server image needed.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Limits           - the biggest canvas every browser can encode
 * 2. stitchPlan()     - canvas size and where each tile is drawn (pure)
 * 3. fullPageFileName() - "github-home-page-desktop.png"
 * 4. downloadFullPage() - fetch tiles, draw, encode, save
 * ---------------------------------------------------------
 *
 * Used by: components/public/full-page-download-button.tsx
 */

import { browserEnv } from '@/lib/section-copy';
import type { PageDevice } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Limits
// ──────────────────────────────────────────────
// Safari refuses canvases above about 16.7 million pixels, and every
// browser caps one side at 32,767 px. A long page at full resolution
// passes both, so the whole image is scaled down evenly to fit.
export const MAX_AREA = 16_000_000;
export const MAX_SIDE = 32_000;

// ──────────────────────────────────────────────
// 2. stitchPlan()
// ──────────────────────────────────────────────
// Tiles are positioned in CSS px (top, height). `pixelWidth` is the real
// width of a tile image, so `scale` turns CSS px into image px, then the
// fit factor shrinks everything if the result is too big.
export type StitchPlan = {
    width: number;
    height: number;
    draws: { src: string; y: number; height: number }[];
};

export function stitchPlan(device: PageDevice, pixelWidth: number): StitchPlan {
    const scale = pixelWidth / device.width;
    const fullWidth = pixelWidth;
    const fullHeight = device.height * scale;
    const fit = Math.min(
        1,
        Math.sqrt(MAX_AREA / (fullWidth * fullHeight)),
        MAX_SIDE / fullHeight,
    );
    const ratio = scale * fit;

    return {
        // Rounded down, so rounding can never push past the limits.
        width: Math.floor(fullWidth * fit),
        height: Math.floor(fullHeight * fit),
        draws: device.tiles.map((tile) => ({
            src: tile.src,
            y: Math.round(tile.top * ratio),
            height: Math.round(tile.height * ratio),
        })),
    };
}

// ──────────────────────────────────────────────
// 3. fullPageFileName()
// ──────────────────────────────────────────────
export function fullPageFileName(label: string, device: string): string {
    const base = `${label} ${device}`
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-|-$/g, '');

    return `${base}.png`;
}

// ──────────────────────────────────────────────
// 4. downloadFullPage()
// ──────────────────────────────────────────────
// Tiles are fetched with CORS, the same way "Copy image" reads images, so
// the canvas is not "tainted" and can be exported.
export async function downloadFullPage(
    device: PageDevice,
    label: string,
): Promise<void> {
    const bitmaps = await Promise.all(
        device.tiles.map(async (tile) => {
            const response = await fetch(tile.src, { mode: 'cors' });
            if (!response.ok) {
                throw new Error(`Tile request failed: ${response.status}`);
            }

            return createImageBitmap(await response.blob());
        }),
    );

    const plan = stitchPlan(device, bitmaps[0]?.width ?? device.width);
    const canvas = document.createElement('canvas');
    canvas.width = plan.width;
    canvas.height = plan.height;
    const context = canvas.getContext('2d');

    plan.draws.forEach((draw, index) => {
        context?.drawImage(bitmaps[index], 0, draw.y, plan.width, draw.height);
        bitmaps[index].close();
    });

    const blob = await new Promise<Blob>((resolve, reject) => {
        canvas.toBlob(
            (result) =>
                result
                    ? resolve(result)
                    : reject(new Error('PNG encode failed')),
            'image/png',
        );
    });

    browserEnv().download(blob, fullPageFileName(label, device.device));
}
