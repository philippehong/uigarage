/**
 * icons
 *
 * Pure helpers for finding a website's best icon: read the icon links in
 * the home page HTML and in the web app manifest, then rank them so the
 * biggest, sharpest file is tried first. No network here, so it is easy
 * to test; fetch-icon.mjs does the downloads.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. attributes()          - one tag's attributes as an object
 * 2. iconCandidates()      - icon links and the manifest URL in HTML
 * 3. manifestCandidates()  - icons listed in a web app manifest
 * 4. rankCandidates()      - biggest first, ICO last, no duplicates
 * 5. readUpTo()            - the first bytes of a download, then stop
 * ---------------------------------------------------------
 *
 * Used by: resources/node/fetch-icon.mjs
 */

// ──────────────────────────────────────────────
// 1. attributes()
// ──────────────────────────────────────────────
// Handles double, single and unquoted values. Names are lowercased,
// because HTML attribute names are case-insensitive.
export function attributes(tag) {
    const found = {};
    const pattern = /([a-zA-Z:-]+)\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'>]+))/g;
    for (const match of tag.matchAll(pattern)) {
        found[match[1].toLowerCase()] = match[2] ?? match[3] ?? match[4] ?? '';
    }
    return found;
}

// The biggest number in a sizes attribute ("16x16 32x32" gives 32).
// "any" means a scalable SVG, which can render at any size.
function largestSize(sizes) {
    if (!sizes) {
        return 0;
    }
    if (/\bany\b/i.test(sizes)) {
        return 1024;
    }
    const numbers = [...sizes.matchAll(/(\d+)\s*x\s*(\d+)/gi)].map((match) =>
        Math.min(Number(match[1]), Number(match[2])),
    );
    return numbers.length ? Math.max(...numbers) : 0;
}

function absolute(href, baseUrl) {
    try {
        const url = new URL(href, baseUrl);
        return url.protocol === 'http:' || url.protocol === 'https:'
            ? url.toString()
            : null;
    } catch {
        return null;
    }
}

// ──────────────────────────────────────────────
// 2. iconCandidates()
// ──────────────────────────────────────────────
// Apple touch icons have no sizes attribute most of the time but are
// 180 px by convention, so they get that size. /favicon.ico is always
// added as a last resort.
export function iconCandidates(html, baseUrl) {
    const icons = [];
    let manifest = null;

    for (const match of String(html).matchAll(/<link\b[^>]*>/gi)) {
        const attrs = attributes(match[0]);
        const rel = (attrs.rel ?? '').toLowerCase().split(/\s+/);
        const url = attrs.href ? absolute(attrs.href, baseUrl) : null;
        if (!url) {
            continue;
        }

        if (rel.includes('manifest')) {
            manifest ??= url;
        } else if (
            rel.includes('apple-touch-icon') ||
            rel.includes('apple-touch-icon-precomposed')
        ) {
            icons.push({
                url,
                size: largestSize(attrs.sizes) || 180,
                source: 'apple-touch-icon',
            });
        } else if (rel.includes('icon')) {
            const svg =
                /\.svg(\?|$)/i.test(url) || (attrs.type ?? '').includes('svg');
            icons.push({
                url,
                size: svg ? 1024 : largestSize(attrs.sizes) || 32,
                source: 'icon',
            });
        }
    }

    icons.push({
        url: new URL('/favicon.ico', baseUrl).toString(),
        size: 16,
        source: 'favicon.ico',
    });

    return { icons, manifest };
}

// ──────────────────────────────────────────────
// 3. manifestCandidates()
// ──────────────────────────────────────────────
// Manifest icons are often 192 and 512 px, the best source there is.
// Paths in a manifest are relative to the manifest file, not the page.
export function manifestCandidates(manifest, manifestUrl) {
    const list = Array.isArray(manifest?.icons) ? manifest.icons : [];
    return list
        .map((icon) => ({
            url: icon?.src ? absolute(icon.src, manifestUrl) : null,
            size: largestSize(icon?.sizes) || 192,
            source: 'manifest',
        }))
        .filter((icon) => icon.url);
}

// ──────────────────────────────────────────────
// 4. rankCandidates()
// ──────────────────────────────────────────────
// Biggest first. ICO files go last: the image library cannot read them.
export function rankCandidates(candidates) {
    const seen = new Set();
    return candidates
        .filter((icon) => {
            if (seen.has(icon.url)) {
                return false;
            }
            seen.add(icon.url);
            return true;
        })
        .sort((a, b) => {
            const aIco = /\.ico(\?|$)/i.test(a.url) ? 1 : 0;
            const bIco = /\.ico(\?|$)/i.test(b.url) ? 1 : 0;
            return aIco - bIco || b.size - a.size;
        });
}

// ──────────────────────────────────────────────
// 5. readUpTo()
// ──────────────────────────────────────────────
// Icon links sit in the <head>, at the top of the page. Some home pages
// are bigger than our 2 MB cap (figma.com), so the page is read up to the
// cap and the rest is dropped, instead of failing.
export async function readUpTo(stream, maxBytes) {
    const reader = stream.getReader();
    const chunks = [];
    let total = 0;
    while (total < maxBytes) {
        const { done, value } = await reader.read();
        if (done) {
            break;
        }
        chunks.push(Buffer.from(value));
        total += value.length;
    }
    await reader.cancel().catch(() => {});

    return Buffer.concat(chunks).subarray(0, maxBytes);
}
