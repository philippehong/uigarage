/**
 * copy-to-ai
 *
 * Puts one section on the clipboard as a PNG image plus its JSON, ready
 * to paste into Claude, ChatGPT or another AI tool (spec 002, US3). When
 * the browser cannot copy an image, it downloads both files instead and
 * says why. It never fails silently.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types            - result and the browser pieces it needs
 * 2. copySectionToAi() - clipboard first, download as the fallback
 * 3. fileBaseName()   - "acme-pricing-pricing-table"
 * 4. browserEnv()     - the real browser pieces
 * 5. toPng()          - public WebP to PNG through a canvas, with footer
 * 6. footerText()     - the brand and source line under the image
 * ---------------------------------------------------------
 *
 * Contract: specs/002-page-first-browsing/contracts/copy-to-ai-payload.md
 * Used by: components/public/copy-to-ai-button.tsx
 */

import type { CopyPayload } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
export type CopyResult =
    | { status: 'copied' }
    | { status: 'downloaded'; reason: 'unsupported' | 'blocked' };

export type CopyEnv = {
    // Missing when the browser has no async clipboard or no ClipboardItem.
    write: ((items: ClipboardItem[]) => Promise<void>) | null;
    makeItem:
        | ((items: Record<string, Promise<Blob> | Blob>) => ClipboardItem)
        | null;
    toPng: (url: string, footer?: string) => Promise<Blob>;
    download: (blob: Blob, filename: string) => void;
};

// ──────────────────────────────────────────────
// 2. copySectionToAi()
// ──────────────────────────────────────────────
// The PNG is handed to ClipboardItem as a Promise, not awaited first:
// Safari drops the click's permission if write() waits on a fetch.
export async function copySectionToAi(
    imageUrl: string,
    payload: CopyPayload,
    env: CopyEnv = browserEnv(),
): Promise<CopyResult> {
    const json = JSON.stringify(payload, null, 2);
    const jsonBlob = new Blob([json], { type: 'text/plain' });
    const png = env.toPng(imageUrl, footerText(payload));
    // Avoid an unhandled rejection when the clipboard path never reads it.
    png.catch(() => undefined);

    if (env.write && env.makeItem) {
        try {
            await env.write([
                env.makeItem({ 'image/png': png, 'text/plain': jsonBlob }),
            ]);

            return { status: 'copied' };
        } catch {
            await downloadBoth(png, imageUrl, json, payload, env);

            return { status: 'downloaded', reason: 'blocked' };
        }
    }

    await downloadBoth(png, imageUrl, json, payload, env);

    return { status: 'downloaded', reason: 'unsupported' };
}

// The image is the PNG when it could be made, else the watermarked WebP
// as served. The JSON always downloads.
async function downloadBoth(
    png: Promise<Blob>,
    imageUrl: string,
    json: string,
    payload: CopyPayload,
    env: CopyEnv,
): Promise<void> {
    const base = fileBaseName(payload);

    try {
        env.download(await png, `${base}.png`);
    } catch {
        const response = await fetch(imageUrl);
        env.download(await response.blob(), `${base}.webp`);
    }

    env.download(
        new Blob([json], { type: 'application/json' }),
        `${base}.json`,
    );
}

// ──────────────────────────────────────────────
// 3. fileBaseName()
// ──────────────────────────────────────────────
// Built from the public source URL (/sites/acme/pricing#pricing-table),
// so the name matches the page a person copied it from.
export function fileBaseName(payload: CopyPayload): string {
    const url = new URL(payload.source, 'https://uigarage.local');
    const parts = url.pathname.split('/').filter(Boolean).slice(1);
    const anchor = url.hash.replace('#', '');

    return [...parts, anchor]
        .filter(Boolean)
        .join('-')
        .toLowerCase()
        .replace(/[^a-z0-9-]+/g, '-');
}

// ──────────────────────────────────────────────
// 4. browserEnv()
// ──────────────────────────────────────────────
export function browserEnv(): CopyEnv {
    const clipboard =
        typeof navigator !== 'undefined' ? navigator.clipboard : undefined;
    const hasItem = typeof ClipboardItem !== 'undefined';

    return {
        write:
            clipboard && typeof clipboard.write === 'function'
                ? (items) => clipboard.write(items)
                : null,
        makeItem: hasItem ? (items) => new ClipboardItem(items) : null,
        toPng,
        download: (blob, filename) => {
            const href = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = href;
            link.download = filename;
            link.click();
            // Revoke later, so the browser has started the download.
            setTimeout(() => URL.revokeObjectURL(href), 10_000);
        },
    };
}

// ──────────────────────────────────────────────
// 5. toPng()
// ──────────────────────────────────────────────
// PNG is the one image type every current browser can put on the
// clipboard, so the public WebP is redrawn on a canvas. Images on screen
// are clean (spec 004), so the brand goes here instead: a dark strip
// under the screenshot, never on top of it. The image host must allow
// CORS for this once images move to a CDN.
export async function toPng(url: string, footer?: string): Promise<Blob> {
    const response = await fetch(url, { mode: 'cors' });
    if (!response.ok) {
        throw new Error(`Image request failed: ${response.status}`);
    }

    const bitmap = await createImageBitmap(await response.blob());
    const strip = footer ? footerHeight(bitmap.width) : 0;
    const canvas = document.createElement('canvas');
    canvas.width = bitmap.width;
    canvas.height = bitmap.height + strip;
    const context = canvas.getContext('2d');

    if (context) {
        context.drawImage(bitmap, 0, 0);
        if (footer) {
            drawFooter(context, footer, bitmap.width, bitmap.height, strip);
        }
    }
    bitmap.close();

    return new Promise((resolve, reject) => {
        canvas.toBlob(
            (blob) =>
                blob ? resolve(blob) : reject(new Error('PNG encode failed')),
            'image/png',
        );
    });
}

// The strip scales with the image, so it reads the same on a 480 px and
// a 1440 px section, with a floor so it never gets unreadable.
export function footerHeight(width: number): number {
    return Math.max(32, Math.round(width * 0.03));
}

function drawFooter(
    context: CanvasRenderingContext2D,
    text: string,
    width: number,
    top: number,
    height: number,
): void {
    const size = Math.round(height * 0.42);
    const pad = Math.round(height * 0.5);

    context.fillStyle = '#16150f';
    context.fillRect(0, top, width, height);
    context.font = `600 ${size}px sans-serif`;
    context.textBaseline = 'middle';
    context.fillStyle = '#ffda18';
    context.fillText('UI Garage', pad, top + height / 2);
    context.fillStyle = '#d9d6cc';
    context.textAlign = 'right';
    context.fillText(text, width - pad, top + height / 2, width * 0.7);
}

// ──────────────────────────────────────────────
// 6. footerText()
// ──────────────────────────────────────────────
// "uigarage.com · stripe.com/pricing": where UI Garage is and which page
// the section came from, without the protocol.
export function footerText(payload: CopyPayload): string {
    const page = payload.page.url
        .replace(/^https?:\/\//, '')
        .replace(/\/$/, '');

    return `uigarage.com · ${page}`;
}
