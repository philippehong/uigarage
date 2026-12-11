/**
 * fetch-meta
 *
 * Reads a page's head tags without a browser: downloads the HTML and
 * parses meta description, Open Graph tags, title and first h1 (spec 006,
 * US6). Used to backfill pages captured before the station sent meta.
 * Called by App\Services\PageMeta\PageMetaFetcher through Laravel Process:
 * one JSON object on stdin, one JSON object on stdout.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings - size cap, timeout, user agent
 * 2. main()   - download, parse, print
 * ---------------------------------------------------------
 *
 * Input:  {"url": "https://linear.app/pricing"}
 * Output: {"ok": true, "meta": {description, og_title, og_description, og_image, title, h1}}
 *         {"ok": false, "message": "..."}
 * Dependency: ./lib/meta.mjs
 */

import { parseMeta } from './lib/meta.mjs';

// ──────────────────────────────────────────────
// 1. Settings
// ──────────────────────────────────────────────
// Head tags sit at the top of the HTML, so 3 MB is more than enough.
const MAX_BYTES = 3 * 1024 * 1024;
const TIMEOUT_MS = 15000;
const USER_AGENT =
    'Mozilla/5.0 (compatible; UIGarageBot/1.0; +https://uigarage.net/bot)';

// ──────────────────────────────────────────────
// 2. main()
// ──────────────────────────────────────────────
// Relative image addresses resolve against the address after redirects.
// Exit code 0 on a failed download: the command logs it and moves on.
async function main() {
    const chunks = [];
    for await (const chunk of process.stdin) {
        chunks.push(chunk);
    }
    const input = JSON.parse(Buffer.concat(chunks).toString('utf8'));

    try {
        const response = await fetch(input.url, {
            headers: { 'user-agent': USER_AGENT, accept: 'text/html' },
            redirect: 'follow',
            signal: AbortSignal.timeout(TIMEOUT_MS),
        });
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }
        const buffer = Buffer.from(await response.arrayBuffer());
        const html = buffer.subarray(0, MAX_BYTES).toString('utf8');
        process.stdout.write(
            JSON.stringify({
                ok: true,
                meta: parseMeta(html, response.url || input.url),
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
