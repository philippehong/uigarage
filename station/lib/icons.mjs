/**
 * icons.mjs
 *
 * Finds the best icon a website offers, for the 256x256 site icon shown
 * next to its name (spec 004). Sites declare icons in several places and
 * sizes; the tiny favicon.ico is the last resort because it looks blurry
 * at 256 px.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. collectIconLinks()  - runs in the page: <link> icons and the manifest
 * 2. declaredSize()      - "180x180 32x32" -> 180, "any" (SVG) -> 1024
 * 3. rankIcons()         - absolute URLs, best first, conventional paths last
 * 4. manifestIcons()     - icons listed in a web app manifest
 * ---------------------------------------------------------
 *
 * Used by: station/capture.mjs (discoverPages)
 */

// ──────────────────────────────────────────────
// 1. collectIconLinks()
// ──────────────────────────────────────────────
// Passed to page.evaluate(), so it must not use anything outside itself.
// Mask icons (Safari's one-colour SVG) are skipped: they render as a
// black shape. The manifest href is returned too, its icons are often
// the largest (192 or 512 px).
export function collectIconLinks() {
    const icons = [...document.querySelectorAll('link[rel][href]')]
        .filter((link) => {
            const rel = link.getAttribute('rel').toLowerCase();
            return /(^|\s)(icon|apple-touch-icon|apple-touch-icon-precomposed)(\s|$)/.test(
                rel,
            );
        })
        .map((link) => ({
            href: link.getAttribute('href'),
            rel: link.getAttribute('rel').toLowerCase(),
            sizes: link.getAttribute('sizes') ?? '',
            type: link.getAttribute('type') ?? '',
        }));
    const manifest = document.querySelector('link[rel="manifest"][href]');

    return { icons, manifest: manifest ? manifest.getAttribute('href') : null };
}

// ──────────────────────────────────────────────
// 2. declaredSize()
// ──────────────────────────────────────────────
// The size an icon claims, in px. An SVG scales to any size, so it ranks
// above any bitmap. Without a sizes attribute, an apple-touch-icon is
// 180 px by convention and a plain icon is most likely 32 px.
export function declaredSize(icon) {
    const isSvg =
        /svg/i.test(icon.type ?? '') || /\.svg(\?|$)/i.test(icon.href ?? '');
    if (isSvg || /\bany\b/i.test(icon.sizes ?? '')) {
        return 1024;
    }

    const sizes = [
        ...String(icon.sizes ?? '').matchAll(/(\d+)\s*x\s*(\d+)/gi),
    ].map((match) => Math.min(Number(match[1]), Number(match[2])));
    if (sizes.length > 0) {
        return Math.max(...sizes);
    }

    if (/apple-touch-icon/.test(icon.rel ?? '')) {
        return 180;
    }

    return /\.ico(\?|$)/i.test(icon.href ?? '') ? 16 : 32;
}

// ──────────────────────────────────────────────
// 3. rankIcons()
// ──────────────────────────────────────────────
// Every declared icon, biggest first, then the two paths browsers try on
// their own (/apple-touch-icon.png, /favicon.ico). Data URLs and broken
// hrefs are dropped; each URL appears once.
export function rankIcons(icons, pageUrl) {
    const origin = new URL(pageUrl).origin;
    const ranked = icons
        .map((icon) => {
            try {
                const url = new URL(icon.href, pageUrl);
                return url.protocol.startsWith('http')
                    ? { url: url.href, size: declaredSize(icon) }
                    : null;
            } catch {
                return null;
            }
        })
        .filter(Boolean)
        .sort((a, b) => b.size - a.size);

    ranked.push(
        { url: `${origin}/apple-touch-icon.png`, size: 180 },
        { url: `${origin}/favicon.ico`, size: 16 },
    );

    const seen = new Set();
    return ranked.filter((icon) =>
        seen.has(icon.url) ? false : seen.add(icon.url),
    );
}

// ──────────────────────────────────────────────
// 4. manifestIcons()
// ──────────────────────────────────────────────
// A manifest lists { src, sizes, type }. The src is relative to the
// manifest file, not the page, so it is made absolute here.
export function manifestIcons(manifest, manifestUrl) {
    if (!manifest || !Array.isArray(manifest.icons)) {
        return [];
    }

    return manifest.icons
        .filter(
            (icon) =>
                typeof icon?.src === 'string' &&
                !/monochrome/i.test(icon.purpose ?? ''),
        )
        .map((icon) => {
            try {
                return {
                    href: new URL(icon.src, manifestUrl).href,
                    rel: 'manifest',
                    sizes: icon.sizes ?? '',
                    type: icon.type ?? '',
                };
            } catch {
                return null;
            }
        })
        .filter(Boolean);
}
