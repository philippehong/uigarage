/**
 * fetch-icon
 *
 * Finds a website's best icon and saves it as a 256x256 PNG. Reads the
 * home page and its web app manifest, tries the candidates biggest first,
 * and keeps the first one the image library can read. Called by
 * App\Services\Websites\WebsiteIconFetcher through Laravel Process: one
 * JSON object on stdin, one JSON object on stdout.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings     - size, timeouts, user agent
 * 2. get()        - one download with a timeout and a size cap (pages are cut, not refused)
 * 3. candidates() - icon links from the page and the manifest
 * 4. save()       - one candidate to a square 256 PNG
 * 5. main()       - try candidates in order, print the result
 * ---------------------------------------------------------
 *
 * Input:  {"url": "https://github.com/", "out": "/abs/icon.png"}
 * Output: {"ok": true, "source": "manifest", "url": "...", "original": 512}
 *         {"ok": false, "message": "..."}
 * Dependency: sharp. ICO files are not readable by sharp and are skipped.
 */

import sharp from 'sharp';
import {
    iconCandidates,
    manifestCandidates,
    rankCandidates,
    readUpTo,
} from './lib/icons.mjs';

// ──────────────────────────────────────────────
// 1. Settings
// ──────────────────────────────────────────────
// Icons are small, so 2 MB is plenty and stops a wrong link from
// downloading a huge file. The user agent names us, like the station.
const SIZE = 256;
const TIMEOUT_MS = 15000;
const MAX_BYTES = 2 * 1024 * 1024;
const USER_AGENT =
    'Mozilla/5.0 (compatible; UIGarageBot/1.0; +https://uigarage.net/bot)';

// ──────────────────────────────────────────────
// 2. get()
// ──────────────────────────────────────────────
// A page over the cap is cut at the cap: its <head> is at the top. Any
// other file over the cap is refused.
async function get(url, { page = false } = {}) {
    const response = await fetch(url, {
        headers: { 'user-agent': USER_AGENT },
        redirect: 'follow',
        signal: AbortSignal.timeout(TIMEOUT_MS),
    });
    if (!response.ok) {
        throw new Error(`HTTP ${response.status} for ${url}`);
    }
    if (page && response.body) {
        const buffer = await readUpTo(response.body, MAX_BYTES);
        return { buffer, finalUrl: response.url || url };
    }
    const buffer = Buffer.from(await response.arrayBuffer());
    if (buffer.length > MAX_BYTES) {
        throw new Error(`${url} is larger than 2 MB`);
    }
    return { buffer, finalUrl: response.url || url };
}

// ──────────────────────────────────────────────
// 3. candidates()
// ──────────────────────────────────────────────
// The page URL after redirects is the base for relative links. A broken
// manifest only loses its icons, never the whole run.
async function candidates(pageUrl) {
    const page = await get(pageUrl, { page: true });
    const { icons, manifest } = iconCandidates(
        page.buffer.toString('utf8'),
        page.finalUrl,
    );

    let fromManifest = [];
    if (manifest) {
        try {
            const file = await get(manifest);
            fromManifest = manifestCandidates(
                JSON.parse(file.buffer.toString('utf8')),
                file.finalUrl,
            );
        } catch {
            fromManifest = [];
        }
    }

    return rankCandidates([...fromManifest, ...icons]);
}

// ──────────────────────────────────────────────
// 4. save()
// ──────────────────────────────────────────────
// "contain" keeps the whole icon inside the square on a transparent
// background, so a wide logo is never cropped. SVGs render at 256.
async function save(buffer, out) {
    const image = sharp(buffer, { density: 300 });
    const meta = await image.metadata();
    await image
        .resize(SIZE, SIZE, {
            fit: 'contain',
            background: { r: 0, g: 0, b: 0, alpha: 0 },
        })
        .png()
        .toFile(out);
    return Math.min(meta.width ?? 0, meta.height ?? 0);
}

// ──────────────────────────────────────────────
// 5. main()
// ──────────────────────────────────────────────
// Exit code 0 even when no icon was found: that is a normal answer, and
// the site then shows a letter instead. Only a crash exits 1.
async function main() {
    const chunks = [];
    for await (const chunk of process.stdin) {
        chunks.push(chunk);
    }
    const input = JSON.parse(Buffer.concat(chunks).toString('utf8'));

    let list;
    try {
        list = await candidates(input.url);
    } catch (error) {
        process.stdout.write(
            JSON.stringify({
                ok: false,
                message: `Home page: ${error.message}`,
            }),
        );
        return;
    }

    const errors = [];
    for (const candidate of list) {
        try {
            const { buffer } = await get(candidate.url);
            const original = await save(buffer, input.out);
            process.stdout.write(
                JSON.stringify({
                    ok: true,
                    source: candidate.source,
                    url: candidate.url,
                    original,
                }),
            );
            return;
        } catch (error) {
            errors.push(`${candidate.url}: ${error.message}`);
        }
    }

    process.stdout.write(
        JSON.stringify({
            ok: false,
            message: `No readable icon. ${errors.join('; ')}`.slice(0, 1000),
        }),
    );
}

main().catch((error) => {
    process.stderr.write(String(error.stack ?? error));
    process.exit(1);
});
