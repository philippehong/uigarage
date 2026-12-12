/**
 * fonts-source
 *
 * Works out where each font comes from, from the URLs the page loaded:
 * stylesheet links (Google Fonts, Adobe, Fontshare, Bunny) and font file
 * requests. Pure: no browser, so every rule is tested in
 * fonts-source.test.mjs (spec 006, research R2).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. sourceOfHost()     - host of a stylesheet or font file -> source
 * 2. googleFamilies()   - family names asked for in a Google Fonts CSS URL
 * 3. isIconFamily()     - icon fonts are never a type choice
 * 4. describeFonts()    - families seen on the page + URLs -> the station's `fonts` list
 * ---------------------------------------------------------
 *
 * Used by: station/capture.mjs (with lib/fonts.mjs, which reads the page)
 */

// ──────────────────────────────────────────────
// 1. sourceOfHost()
// ──────────────────────────────────────────────
// Returns null for a host that is not a known font service, so the
// caller can decide between "self_hosted" and "unknown".
const SERVICES = [
    [/(^|\.)fonts\.(googleapis|gstatic)\.com$/, 'google'],
    [/(^|\.)typekit\.(net|com)$/, 'adobe'],
    [/(^|\.)fontshare\.com$/, 'fontshare'],
    [/(^|\.)fonts\.bunny\.net$/, 'bunny'],
];

export function sourceOfHost(host) {
    const value = String(host ?? '').toLowerCase();
    for (const [pattern, source] of SERVICES) {
        if (pattern.test(value)) return source;
    }
    return null;
}

// ──────────────────────────────────────────────
// 2. googleFamilies()
// ──────────────────────────────────────────────
// css?family=Inter:wght@400;600&family=DM+Serif+Display (css2) and
// css?family=Inter:400,600|Roboto (old API) both name their families.
export function googleFamilies(href) {
    let url;
    try {
        url = new URL(href);
    } catch {
        return [];
    }
    if (sourceOfHost(url.hostname) !== 'google') return [];
    return url.searchParams
        .getAll('family')
        .flatMap((value) => value.split('|'))
        .map((value) => value.split(':')[0].replace(/\+/g, ' ').trim())
        .filter(Boolean);
}

// ──────────────────────────────────────────────
// 3. isIconFamily()
// ──────────────────────────────────────────────
export function isIconFamily(family) {
    return /icon|awesome|glyph|material symbols|dashicons|ionicons/i.test(
        String(family ?? ''),
    );
}

// ──────────────────────────────────────────────
// 4. describeFonts()
// ──────────────────────────────────────────────
// `seen` is what lib/fonts.mjs read: one entry per family and role with
// weights, uses, whether a web face was loaded for it and whether the
// browser may have fallen back. `stylesheets` and `fontFiles` are URLs.
// `siteHost` is the page's own host.
//
// Rules, in order:
// - named in a Google Fonts CSS URL       -> google
// - no web face loaded for it             -> system
// - only one known service loaded fonts   -> that service
// - font files only from the site or a CDN -> self_hosted
// - anything else                         -> unknown
export function describeFonts({ seen, stylesheets, fontFiles, siteHost }) {
    const googleNames = new Set(
        stylesheets.flatMap(googleFamilies).map((name) => name.toLowerCase()),
    );
    const hostOf = (href) => {
        try {
            return new URL(href).hostname.toLowerCase();
        } catch {
            return '';
        }
    };
    const fileHosts = [...new Set(fontFiles.map(hostOf).filter(Boolean))];
    const services = [
        ...new Set(
            [...stylesheets.map(hostOf), ...fileHosts]
                .map(sourceOfHost)
                .filter(Boolean),
        ),
    ];
    const ownHosts = fileHosts.filter((host) => sourceOfHost(host) === null);
    const site = String(siteHost ?? '')
        .toLowerCase()
        .replace(/^www\./, '');
    const firstOwnHost =
        ownHosts.find((host) => host.endsWith(site)) ?? ownHosts[0] ?? null;

    return seen
        .filter((entry) => entry.family && !isIconFamily(entry.family))
        .map((entry) => {
            const name = entry.family.toLowerCase();
            let source = 'unknown';
            let fileHost = null;
            if (googleNames.has(name)) {
                source = 'google';
                fileHost = 'fonts.gstatic.com';
            } else if (!entry.webFont) {
                source = 'system';
            } else if (services.length === 1 && ownHosts.length === 0) {
                source = services[0];
                fileHost = fileHosts[0] ?? null;
            } else if (ownHosts.length > 0 && services.length === 0) {
                source = 'self_hosted';
                fileHost = firstOwnHost;
            }
            return {
                family: entry.family,
                role: entry.role,
                weights: [...entry.weights].sort((a, b) => a - b),
                uses: entry.uses,
                source,
                file_host: fileHost,
                uncertain: Boolean(entry.uncertain),
                // CSS generic fallback, for the server's category guess.
                fallback: entry.fallback ?? null,
            };
        })
        .slice(0, 20);
}
