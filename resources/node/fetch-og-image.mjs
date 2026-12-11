/**
 * fetch-og-image
 *
 * Downloads a page's Open Graph image and saves our own AVIF copy, at
 * most 1200 px wide (spec 006, US6). We keep a copy because the site's
 * image address can change or vanish. Called by
 * App\Services\PageMeta\OgImageFetcher through Laravel Process: one JSON
 * object on stdin, one JSON object on stdout.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings - width, size cap, timeout, user agent
 * 2. get()    - one download with a timeout, a type check and a size cap
 * 3. main()   - download, resize, write AVIF, print the size
 * ---------------------------------------------------------
 *
 * Input:  {"url": "https://stripe.com/img/og.png", "out": "/abs/og.avif"}
 * Output: {"ok": true, "width": 1200, "height": 630}
 *         {"ok": false, "message": "..."}
 * Dependency: sharp.
 */

import sharp from 'sharp';

// ──────────────────────────────────────────────
// 1. Settings
// ──────────────────────────────────────────────
// Social cards are 1200x630 by convention, so 1200 px wide loses nothing.
// 5 MB stops a wrong link from downloading something huge.
const MAX_WIDTH = 1200;
const MAX_BYTES = 5 * 1024 * 1024;
const TIMEOUT_MS = 10000;
const USER_AGENT =
    'Mozilla/5.0 (compatible; UIGarageBot/1.0; +https://uigarage.net/bot)';

// ──────────────────────────────────────────────
// 2. get()
// ──────────────────────────────────────────────
// The content type must say image. The size is checked from the header
// first and again on the bytes, since the header can be missing.
async function get(url) {
    const response = await fetch(url, {
        headers: { 'user-agent': USER_AGENT, accept: 'image/*' },
        redirect: 'follow',
        signal: AbortSignal.timeout(TIMEOUT_MS),
    });
    if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
    }
    const type = response.headers.get('content-type') ?? '';
    if (!type.startsWith('image/')) {
        throw new Error(`Not an image (${type || 'no content type'})`);
    }
    if (Number(response.headers.get('content-length') ?? 0) > MAX_BYTES) {
        throw new Error('Larger than 5 MB');
    }
    const buffer = Buffer.from(await response.arrayBuffer());
    if (buffer.length > MAX_BYTES) {
        throw new Error('Larger than 5 MB');
    }
    return buffer;
}

// ──────────────────────────────────────────────
// 3. main()
// ──────────────────────────────────────────────
// Exit code 0 when the image is unusable: that is a normal answer and
// the page just shows no social card. Only a crash exits 1.
async function main() {
    const chunks = [];
    for await (const chunk of process.stdin) {
        chunks.push(chunk);
    }
    const input = JSON.parse(Buffer.concat(chunks).toString('utf8'));

    try {
        const buffer = await get(input.url);
        const info = await sharp(buffer, { animated: false })
            .rotate()
            .resize({ width: MAX_WIDTH, withoutEnlargement: true })
            .avif({ quality: 60 })
            .toFile(input.out);
        process.stdout.write(
            JSON.stringify({
                ok: true,
                width: info.width,
                height: info.height,
            }),
        );
    } catch (error) {
        process.stdout.write(
            JSON.stringify({ ok: false, message: error.message }),
        );
    }
}

main().catch((error) => {
    process.stderr.write(`${error.stack ?? error.message}\n`);
    process.exit(1);
});
