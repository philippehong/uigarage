/**
 * urls
 *
 * URL helpers for the capture script: which links on a website are worth
 * capturing, how to clean them, and which page type a path suggests.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. bareHost()          - host without "www." for same-site checks
 * 2. cleanPageUrl()      - drop query, hash and trailing slash; null when off-site
 * 3. PRIORITY_PATTERNS   - paths we want first, in order
 * 4. localePrefix()      - "/au" when the home page redirected to a locale
 * 5. pickPagesToCapture()- known pages, key pages, then main-navigation pages (fallback: ranked links)
 *    isLanguageCopy()    - /fr, /de: the same site in another language
 * 6. pageTypeFromPath()  - page type slug guessed from the URL path
 * 7. homeUrlFor()        - the page the station explores the site from
 * 8. withTrailingSlash() - the same address with a final slash
 * ---------------------------------------------------------
 *
 * Used by: station/capture.mjs
 * Tests: station/lib/urls.test.mjs
 */

// ──────────────────────────────────────────────
// 1. bareHost()
// ──────────────────────────────────────────────
// The server treats "www.stripe.com" and "stripe.com" as the same website
// (DomainNormaliser), so the script compares hosts the same way.
export function bareHost(host) {
    return String(host)
        .toLowerCase()
        .replace(/^www\./, '');
}

// ──────────────────────────────────────────────
// 2. cleanPageUrl()
// ──────────────────────────────────────────────
// The station API refuses query strings, and the same page reached with
// and without a trailing slash must not be captured twice. Links to files
// (PDF, images) and to other sites return null.
const FILE_EXTENSION =
    /\.(pdf|png|jpe?g|gif|svg|webp|zip|dmg|exe|mp4|mov|xml|json|txt|rss)$/i;

export function cleanPageUrl(href, baseUrl, websiteDomain) {
    let url;
    try {
        url = new URL(href, baseUrl);
    } catch {
        return null;
    }

    if (url.protocol !== 'https:' && url.protocol !== 'http:') {
        return null;
    }

    if (bareHost(url.hostname) !== bareHost(websiteDomain)) {
        return null;
    }

    if (FILE_EXTENSION.test(url.pathname)) {
        return null;
    }

    url.search = '';
    url.hash = '';
    const path = url.pathname.replace(/\/+$/, '') || '/';

    return `${url.protocol}//${url.host}${path}`;
}

// ──────────────────────────────────────────────
// 3. PRIORITY_PATTERNS
// ──────────────────────────────────────────────
// Marketing pages carry the most varied, useful sections. Legal pages,
// single blog posts and account pages carry little, so they never make it
// in. Earlier patterns win when there are more candidates than room.
export const PRIORITY_PATTERNS = [
    /^\/pricing$/,
    /^\/(product|products|features|platform)$/,
    /^\/(about|about-us|company)$/,
    /^\/(customers|case-studies|stories)$/,
    /^\/enterprise$/,
    /^\/(integrations|marketplace)$/,
    /^\/(contact|contact-us|contact-sales)$/,
    /^\/(blog|news)$/,
    /^\/changelog$/,
    /^\/(careers|jobs)$/,
    /^\/security$/,
    /^\/(product|products|features|solutions)\/[^/]+$/,
];

// Sign-in pages can sit deeper (raycast.com/users/sign_in), and
// /download/mac starts a file download instead of showing a page.
const SKIP_PATTERN =
    /^\/(legal|privacy|terms|cookies?|login|log-in|signin|sign-in|signup|sign-up|register|account|dashboard|cart|checkout|search|tag|tags|author|cdn-cgi)(\/|$)|\/(log_?in|log-in|sign_?in|sign-in|sign_?up|sign-up)(\/|$)|^\/downloads?\/./i;

// ──────────────────────────────────────────────
// 4. localePrefix()
// ──────────────────────────────────────────────
// Some sites send visitors to a country version: stripe.com becomes
// stripe.com/au, and every link starts with /au. We only treat a first
// path part as a locale when the home page itself redirected there, so
// a real page such as /ai is never mistaken for one.
const LOCALE_SEGMENT = /^\/[a-z]{2}(?:[-_][a-z]{2,4})?$/i;

export function localePrefix(homePath) {
    const clean = String(homePath).replace(/\/+$/, '');

    return LOCALE_SEGMENT.test(clean) ? clean.toLowerCase() : '';
}

// Accepts a full URL or a bare path ("/pricing"). Exported for details.mjs.
export function pathWithoutLocale(url, prefix) {
    const raw = String(url).startsWith('/')
        ? String(url)
        : new URL(url).pathname;
    const path = raw.replace(/\/+$/, '') || '/';
    if (
        prefix &&
        (path.toLowerCase() === prefix ||
            path.toLowerCase().startsWith(`${prefix}/`))
    ) {
        return path.slice(prefix.length) || '/';
    }

    return path;
}

// ──────────────────────────────────────────────
// 5. pickPagesToCapture()
// ──────────────────────────────────────────────
// Pages the server already knows always come first (they carry an id).
// skipPaths are pages already captured, never picked again.
// Then every page in the main navigation, in menu order: that is where
// a site lists its top pages (Stripe: Payments, Billing, Connect...).
// Account and legal pages are skipped, and so are deep paths
// (/customers/shopify): one level below a section at most.
// A site with no usable navigation falls back to the home page links
// ranked by type. `max` is only a safety cap so one website cannot run
// past the claim timeout.
// Paths are compared without the locale, so "/" and "/au" are one page.
const NAV_MAX_DEPTH = 2;

// Pages every site should have when they exist, taken before the menu
// fills the cap. Webflow's menu has 20+ feature pages, which used to push
// out Pricing, Customers and Blog.
const KEY_PAGES = [
    /^\/pricing$/,
    /^\/(customers|case-studies|stories)$/,
    /^\/enterprise$/,
    /^\/(blog|news)$/,
    /^\/(contact|contact-us|contact-sales)$/,
];

// Feature pages look alike, so a few are enough.
const FEATURE_PAGE = /^\/(feature|features|product|products)\/[^/]+$/;
const MAX_FEATURE_PAGES = 8;

// webflow.com/fr is the home page in French. Only real language codes
// count, so a page like /ai or /go is never dropped.
const LANGUAGE_CODES = new Set(
    'ar bg cs da de el en es et fi fr he hi hr hu id it ja ko lt lv ms nb nl no pl pt ro ru sk sl sr sv th tr uk vi zh'.split(
        ' ',
    ),
);

export function isLanguageCopy(path) {
    const first = path.split('/').filter(Boolean)[0] ?? '';
    const match = /^([a-z]{2})(?:[-_][a-z]{2,4})?$/i.exec(first);

    return match !== null && LANGUAGE_CODES.has(match[1].toLowerCase());
}

export function pickPagesToCapture(
    knownUrls,
    foundUrls,
    max,
    prefix = '',
    navUrls = [],
    skipPaths = [],
) {
    const chosen = [];
    // Pages the server already has (in review or published) count as
    // seen, so "Find new pages" never captures them again.
    const seen = new Set(
        skipPaths.map((path) => pathWithoutLocale(path, prefix)),
    );

    let features = 0;
    const add = (url) => {
        const key = pathWithoutLocale(url, prefix);
        if (seen.has(key) || chosen.length >= max) {
            return;
        }
        if (FEATURE_PAGE.test(key)) {
            if (features >= MAX_FEATURE_PAGES) {
                return;
            }
            features += 1;
        }
        seen.add(key);
        chosen.push(url);
    };

    knownUrls.forEach(add);

    const usable = (url) => {
        const path = pathWithoutLocale(url, prefix);

        return !SKIP_PATTERN.test(path) && !isLanguageCopy(path);
    };

    const nav = navUrls.filter((url) => {
        const path = pathWithoutLocale(url, prefix);
        const depth = path.split('/').filter(Boolean).length;

        return path !== '/' && depth <= NAV_MAX_DEPTH && usable(url);
    });
    if (nav.length > 0) {
        const everywhere = [...nav, ...foundUrls.filter(usable)];
        KEY_PAGES.forEach((pattern) => {
            const url = everywhere.find((link) =>
                pattern.test(pathWithoutLocale(link, prefix)),
            );
            if (url) {
                add(url);
            }
        });
        nav.forEach(add);

        return chosen;
    }

    const ranked = foundUrls
        .map((url, order) => {
            const path = pathWithoutLocale(url, prefix);
            const rank = PRIORITY_PATTERNS.findIndex((pattern) =>
                pattern.test(path),
            );
            return { url, path, order, rank };
        })
        .filter(
            (link) =>
                link.rank !== -1 &&
                !SKIP_PATTERN.test(link.path) &&
                !isLanguageCopy(link.path),
        )
        .sort((a, b) => a.rank - b.rank || a.order - b.order);

    ranked.forEach((link) => add(link.url));

    return chosen;
}

// ──────────────────────────────────────────────
// 6. pageTypeFromPath()
// ──────────────────────────────────────────────
// A first guess the editor confirms in review. Slugs must exist in the
// page_types table (TaxonomySeeder), or the server refuses the result,
// so anything unclear returns null instead of a wrong slug.
const PAGE_TYPE_RULES = [
    [/^\/(home|homepage|index(\.html?)?)?$/, 'home'],
    [/^\/pricing$/, 'pricing'],
    [/^\/(about|about-us|company)$/, 'about'],
    [/^\/(customers|case-studies|stories)$/, 'customers'],
    [/^\/(customers|case-studies|stories)\/[^/]+$/, 'case-study'],
    [/^\/(contact|contact-us|contact-sales)$/, 'contact'],
    [/^\/(blog|news)$/, 'blog-index'],
    // Dated paths too: /blog/2026/05/launch.
    [/^\/(blog|news)(\/[^/]+){1,3}$/, 'blog-post'],
    [/^\/(changelog|release-notes)(\/[^/]+){0,3}$/, 'changelog'],
    [/^\/(careers|jobs)$/, 'careers'],
    [/^\/(integrations|marketplace)$/, 'integrations'],
    [
        /^\/(product|products|feature|features|platform|enterprise|security|solutions)(\/[^/]+)?$/,
        'product-and-features',
    ],
    [/^\/docs(\/|$)/, 'docs'],
];

export function pageTypeFromPath(url, prefix = '') {
    const clean = pathWithoutLocale(url, prefix);
    const rule = PAGE_TYPE_RULES.find(([pattern]) => pattern.test(clean));

    return rule ? rule[1] : null;
}

// ──────────────────────────────────────────────
// 7. homeUrlFor()
// ──────────────────────────────────────────────
// Discovery reads the main menu, so it must start on the home page. The
// first queued page is not it: Framer's /enterprise has a smaller menu
// (8 links instead of 13), so /mcp, /agents and others were missed.
export function homeUrlFor(knownUrls, domain) {
    return (
        knownUrls.find((url) => new URL(url).pathname === '/') ??
        `https://${domain}/`
    );
}

// ──────────────────────────────────────────────
// 8. withTrailingSlash()
// ──────────────────────────────────────────────
// cleanPageUrl() drops the final slash. A few sites only serve the slashed
// address (framer.com/blog/harness-2/), so the station retries a 404 with it.
export function withTrailingSlash(url) {
    const address = new URL(url);
    if (!address.pathname.endsWith('/')) {
        address.pathname = `${address.pathname}/`;
    }

    return address.toString();
}
