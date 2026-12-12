/**
 * section-copy
 *
 * Puts one section on the clipboard in two steps, the "Copy prompt"
 * flow: first the prompt text (lib/section-prompt), then, from the
 * toast's "Copy image" button, the section image as PNG. They are two
 * writes because chat apps keep only one kind of thing from a paste:
 * one item holding both an image and text lost one of them (2026-12-12).
 * When the browser cannot copy, the file is downloaded instead and the
 * caller says why. It never fails silently.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types               - result and the browser pieces it needs
 * 2. copyPromptText()    - the prompt, or a .md download as the fallback
 * 3. copySectionImage()  - the PNG, or a download as the fallback
 * 3b. downloadSectionImage() - just the image, PNG or the AVIF as served
 * 4. fileBaseName()      - "acme-pricing-pricing-table"
 * 5. browserEnv()        - the real browser pieces
 * 6. toPng()             - footer-marked AVIF to PNG through a canvas
 * ---------------------------------------------------------
 *
 * Used by: components/public/copy-prompt-button.tsx,
 *          components/public/download-image-button.tsx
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
    // Plain text copy, which works in browsers without ClipboardItem.
    writeText: ((text: string) => Promise<void>) | null;
    toPng: (url: string) => Promise<Blob>;
    download: (blob: Blob, filename: string) => void;
};

// ──────────────────────────────────────────────
// 2. copyPromptText()
// ──────────────────────────────────────────────
// Text only, so every chat box pastes it. A blocked clipboard downloads
// the prompt as a Markdown file the person can open or drop in.
export async function copyPromptText(
    prompt: string,
    payload: CopyPayload,
    env: CopyEnv = browserEnv(),
): Promise<CopyResult> {
    if (env.writeText) {
        try {
            await env.writeText(prompt);

            return { status: 'copied' };
        } catch {
            env.download(
                promptBlob(prompt),
                `${fileBaseName(payload)}-prompt.md`,
            );

            return { status: 'downloaded', reason: 'blocked' };
        }
    }

    env.download(promptBlob(prompt), `${fileBaseName(payload)}-prompt.md`);

    return { status: 'downloaded', reason: 'unsupported' };
}

function promptBlob(prompt: string): Blob {
    return new Blob([prompt], { type: 'text/markdown' });
}

// ──────────────────────────────────────────────
// 3. copySectionImage()
// ──────────────────────────────────────────────
// The PNG is handed to ClipboardItem as a Promise, not awaited first:
// Safari drops the click's permission if write() waits on a fetch.
export async function copySectionImage(
    imageUrl: string,
    payload: CopyPayload,
    env: CopyEnv = browserEnv(),
): Promise<CopyResult> {
    const png = env.toPng(imageUrl);
    // Avoid an unhandled rejection when the clipboard path never reads it.
    png.catch(() => undefined);

    if (env.write && env.makeItem) {
        try {
            await env.write([env.makeItem({ 'image/png': png })]);

            return { status: 'copied' };
        } catch {
            await downloadImage(png, imageUrl, payload, env);

            return { status: 'downloaded', reason: 'blocked' };
        }
    }

    await downloadImage(png, imageUrl, payload, env);

    return { status: 'downloaded', reason: 'unsupported' };
}

// The PNG when it could be made, else the footer-marked AVIF as served.
async function downloadImage(
    png: Promise<Blob>,
    imageUrl: string,
    payload: CopyPayload,
    env: CopyEnv,
): Promise<void> {
    const base = fileBaseName(payload);

    try {
        env.download(await png, `${base}.png`);
    } catch {
        const response = await fetch(imageUrl);
        // A 429 (download limit) must not save an error page as an image.
        if (!response.ok) {
            throw new Error(`Image request failed: ${response.status}`);
        }
        env.download(await response.blob(), `${base}.avif`);
    }
}

// ──────────────────────────────────────────────
// 3b. downloadSectionImage()
// ──────────────────────────────────────────────
// The Download button. Same file name and PNG as "Copy image". If the PNG cannot be made (canvas blocked by CORS), the AVIF is
// saved as served, so the person always gets a file.
export async function downloadSectionImage(
    imageUrl: string,
    payload: CopyPayload,
    env: Pick<CopyEnv, 'toPng' | 'download'> = browserEnv(),
): Promise<void> {
    const base = fileBaseName(payload);

    try {
        env.download(await env.toPng(imageUrl), `${base}.png`);
    } catch {
        const response = await fetch(imageUrl);
        // A 429 (download limit) must not save an error page as an image.
        if (!response.ok) {
            throw new Error(`Image request failed: ${response.status}`);
        }
        if (!response.ok) {
            throw new Error(`Image request failed: ${response.status}`);
        }
        env.download(await response.blob(), `${base}.avif`);
    }
}

// ──────────────────────────────────────────────
// 4. fileBaseName()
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
// 5. browserEnv()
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
        writeText:
            clipboard && typeof clipboard.writeText === 'function'
                ? (text) => clipboard.writeText(text)
                : null,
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
// 6. toPng()
// ──────────────────────────────────────────────
// PNG is the one image type every current browser can put on the
// clipboard, so the public AVIF is redrawn on a canvas. The image host
// must allow CORS for this once images move to a CDN.
export async function toPng(url: string): Promise<Blob> {
    const response = await fetch(url, { mode: 'cors' });
    if (!response.ok) {
        throw new Error(`Image request failed: ${response.status}`);
    }

    const bitmap = await createImageBitmap(await response.blob());
    const canvas = document.createElement('canvas');
    canvas.width = bitmap.width;
    canvas.height = bitmap.height;
    canvas.getContext('2d')?.drawImage(bitmap, 0, 0);
    bitmap.close();

    return new Promise((resolve, reject) => {
        canvas.toBlob(
            (blob) =>
                blob ? resolve(blob) : reject(new Error('PNG encode failed')),
            'image/png',
        );
    });
}
