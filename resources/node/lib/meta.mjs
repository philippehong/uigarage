/**
 * meta
 *
 * Reads a page's head tags from its HTML (spec 006, US6): meta
 * description, Open Graph title, description and image (Twitter image as
 * fallback), plus the HTML title and first h1 for page type rules. Used
 * by the station on the rendered page and by the server's backfill.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. parseMeta()  - HTML -> { description, og_title, og_description, og_image, title, h1 }
 * 2. Helpers      - entity decoding, text cleanup, absolute URLs
 * ---------------------------------------------------------
 *
 * Dependencies: ./icons.mjs attributes()
 */

import { attributes } from './icons.mjs';

const MAX_TEXT = 500;

// ──────────────────────────────────────────────
// 1. parseMeta()
// ──────────────────────────────────────────────
// The first value wins for each key, like browsers and social sites do.
// Empty values are null, so the server never stores "".
export function parseMeta(html, baseUrl) {
    const source = String(html ?? '');
    const found = {};

    for (const match of source.matchAll(/<meta\b[^>]*>/gi)) {
        const attrs = attributes(match[0]);
        const key = (attrs.property ?? attrs.name ?? '').toLowerCase();
        const value = attrs.content;
        if (key && value !== undefined && found[key] === undefined) {
            found[key] = value;
        }
    }

    const title = source.match(/<title\b[^>]*>([\s\S]*?)<\/title>/i)?.[1];
    const h1 = source.match(/<h1\b[^>]*>([\s\S]*?)<\/h1>/i)?.[1];
    const image =
        found['og:image'] ??
        found['og:image:url'] ??
        found['og:image:secure_url'] ??
        found['twitter:image'] ??
        found['twitter:image:src'];

    return {
        description: text(found.description),
        og_title: text(found['og:title']),
        og_description: text(found['og:description']),
        og_image: image ? absolute(decode(image.trim()), baseUrl) : null,
        title: text(title),
        h1: text(h1),
    };
}

// ──────────────────────────────────────────────
// 2. Helpers
// ──────────────────────────────────────────────
function decode(value) {
    return value
        .replace(/&#(\d+);/g, (_, code) => String.fromCodePoint(Number(code)))
        .replace(/&#x([0-9a-f]+);/gi, (_, code) =>
            String.fromCodePoint(parseInt(code, 16)),
        )
        .replace(/&quot;/g, '"')
        .replace(/&#39;|&apos;/g, "'")
        .replace(/&lt;/g, '<')
        .replace(/&gt;/g, '>')
        .replace(/&nbsp;/g, ' ')
        .replace(/&amp;/g, '&');
}

// Tags inside an h1 (spans, icons) are dropped; spaces are collapsed.
function text(value) {
    if (value === undefined || value === null) return null;
    const clean = decode(String(value).replace(/<[^>]*>/g, ' '))
        .replace(/\s+/g, ' ')
        .trim();
    return clean === '' ? null : clean.slice(0, MAX_TEXT);
}

function absolute(href, baseUrl) {
    try {
        const url = new URL(href, baseUrl);
        return url.protocol === 'http:' || url.protocol === 'https:'
            ? url.toString().slice(0, 2048)
            : null;
    } catch {
        return null;
    }
}
