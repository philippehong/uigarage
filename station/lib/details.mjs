/**
 * details.mjs
 *
 * Detail pages: one article from each listing page a website has. The
 * menu links to /blog, never to a single post, so without this step no
 * site ever had a blog post captured.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. LISTINGS          - listing paths and the page type of their children
 * 2. listingsToOpen()  - the first listing of each kind among the links
 * 3. rankDetailLinks() - article links under a listing, best first
 *    pickDetailLink()  - the best one, or null
 * 4. collectContentLinks() - links outside header, nav and footer (browser)
 * ---------------------------------------------------------
 *
 * At most one detail page per listing: they are for showing what an
 * article page looks like, not for archiving the blog.
 *
 * Used by: station/capture.mjs (findDetailPages)
 * Tests: station/lib/details.test.mjs
 */

import { pathWithoutLocale } from './urls.mjs';

// ──────────────────────────────────────────────
// 1. LISTINGS
// ──────────────────────────────────────────────
// Docs are left out: most sites keep them on another host
// (docs.stripe.com), which the station treats as another website.
export const LISTINGS = [
    { kind: 'blog', path: /^\/(blog|news)$/ },
    { kind: 'customers', path: /^\/(customers|case-studies|stories)$/ },
    { kind: 'changelog', path: /^\/(changelog|release-notes)$/ },
];

// Parts of a path that make a page another list, not an article:
// /blog/category/design, /blog/tag/ai, /blog/page/2. A number is only a
// page number at the end (/blog/2); inside a dated path it is fine.
const NOT_AN_ARTICLE =
    /^(page|category|categories|tag|tags|topic|topics|author|authors|archive|feed|rss|search|all)$/i;
const PAGE_NUMBER = /^\d+$/;

// Deep enough for dated paths (/blog/2026/05/launch), no deeper.
const MAX_EXTRA_DEPTH = 3;

// ──────────────────────────────────────────────
// 2. listingsToOpen()
// ──────────────────────────────────────────────
// `urls` in priority order (pages being captured first, then menu links,
// then other links). Returns [{ kind, url }], one per kind.
export function listingsToOpen(urls, prefix = '') {
    const found = new Map();

    for (const url of urls) {
        const path = pathWithoutLocale(url, prefix);
        const listing = LISTINGS.find((item) => item.path.test(path));
        if (listing && !found.has(listing.kind)) {
            found.set(listing.kind, url);
        }
    }

    return [...found].map(([kind, url]) => ({ kind, url }));
}

// ──────────────────────────────────────────────
// 3. pickDetailLink()
// ──────────────────────────────────────────────
// `links` are the listing page's content links in page order, already
// cleaned (cleanPageUrl). A listing shows its newest or featured article
// first, so the first child link is the one. `isWanted(url, path)` lets
// the caller drop pages it already has or robots.txt refuses.
// Article slugs are several words ("/blog/how-we-ship"), while category
// links are often one ("/blog/corporate" on Stripe), so a hyphenated
// slug wins and any other child link is the fallback.
export function rankDetailLinks(
    listingUrl,
    links,
    prefix = '',
    isWanted = () => true,
) {
    const listingPath = pathWithoutLocale(listingUrl, prefix);
    const articles = [
        ...new Set(
            links.filter((url) => {
                const path = pathWithoutLocale(url, prefix);
                if (!path.startsWith(`${listingPath}/`)) {
                    return false;
                }
                const extra = path
                    .slice(listingPath.length + 1)
                    .split('/')
                    .filter(Boolean);

                return (
                    extra.length > 0 &&
                    extra.length <= MAX_EXTRA_DEPTH &&
                    !extra.some((part) => NOT_AN_ARTICLE.test(part)) &&
                    !PAGE_NUMBER.test(extra.at(-1)) &&
                    isWanted(url, path)
                );
            }),
        ),
    ];
    const hasWordsSlug = (url) => /-/.test(url.split('/').pop());

    return [
        ...articles.filter(hasWordsSlug),
        ...articles.filter((url) => !hasWordsSlug(url)),
    ];
}

// The best candidate. The station checks that it opens before using it
// (a listing can link to a removed post: Framer's /blog/harness-2 is 404).
export function pickDetailLink(
    listingUrl,
    links,
    prefix = '',
    isWanted = () => true,
) {
    return rankDetailLinks(listingUrl, links, prefix, isWanted)[0] ?? null;
}

// ──────────────────────────────────────────────
// 4. collectContentLinks()
// ──────────────────────────────────────────────
// Runs in the browser. Header, menu and footer links are left out, so a
// category menu above the posts is never mistaken for the first post.
export function collectContentLinks() {
    const chrome =
        'header, nav, footer, [role="banner"], [role="navigation"], [role="contentinfo"]';

    return [...document.querySelectorAll('a[href]')]
        .filter((link) => !link.closest(chrome))
        .map((link) => link.href);
}
