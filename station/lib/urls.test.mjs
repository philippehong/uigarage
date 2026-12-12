// @vitest-environment node
/**
 * urls.test
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. cleanPageUrl()       - same-site, clean, no files
 * 2. pickPagesToCapture() - known first, then navigation (fallback: ranked links)
 * 3. pageTypeFromPath()   - slug guesses and nulls
 * 4. Locale prefixes      - stripe.com/au and friends
 * 5. homeUrlFor()         - discovery starts on the home page
 * 6. withTrailingSlash()  - adds the final slash once
 * 7. Webflow page choice  - no language copies, key pages first, 8 feature pages
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import {
    cleanPageUrl,
    homeUrlFor,
    isLanguageCopy,
    withTrailingSlash,
    localePrefix,
    pageTypeFromPath,
    pickPagesToCapture,
} from './urls.mjs';

// ──────────────────────────────────────────────
// 1. cleanPageUrl()
// ──────────────────────────────────────────────
describe('cleanPageUrl', () => {
    const base = 'https://stripe.com/';

    it('drops the query, hash and trailing slash', () => {
        expect(
            cleanPageUrl('/pricing/?ref=nav#plans', base, 'stripe.com'),
        ).toBe('https://stripe.com/pricing');
    });

    it('treats www and the bare domain as the same site', () => {
        expect(
            cleanPageUrl('https://www.stripe.com/about', base, 'stripe.com'),
        ).toBe('https://www.stripe.com/about');
    });

    it('refuses other sites, files and non-web links', () => {
        expect(
            cleanPageUrl('https://github.com/', base, 'stripe.com'),
        ).toBeNull();
        expect(cleanPageUrl('/report.pdf', base, 'stripe.com')).toBeNull();
        expect(
            cleanPageUrl('mailto:sales@stripe.com', base, 'stripe.com'),
        ).toBeNull();
        expect(cleanPageUrl('http://[bad', base, 'stripe.com')).toBeNull();
    });

    it('keeps the root path as "/"', () => {
        expect(cleanPageUrl('https://stripe.com', base, 'stripe.com')).toBe(
            'https://stripe.com/',
        );
    });
});

// ──────────────────────────────────────────────
// 2. pickPagesToCapture()
// ──────────────────────────────────────────────
describe('pickPagesToCapture', () => {
    it('puts known pages first, then the best ranked links', () => {
        const found = [
            'https://stripe.com/blog',
            'https://stripe.com/legal',
            'https://stripe.com/pricing',
            'https://stripe.com/random',
            'https://stripe.com/about',
        ];

        expect(pickPagesToCapture(['https://stripe.com/'], found, 4)).toEqual([
            'https://stripe.com/',
            'https://stripe.com/pricing',
            'https://stripe.com/about',
            'https://stripe.com/blog',
        ]);
    });

    it('never picks the same path twice', () => {
        const found = [
            'https://stripe.com/pricing',
            'https://www.stripe.com/pricing',
        ];

        expect(pickPagesToCapture([], found, 5)).toEqual([
            'https://stripe.com/pricing',
        ]);
    });

    it('stops at the maximum', () => {
        expect(
            pickPagesToCapture(
                ['https://a.com/', 'https://a.com/pricing'],
                ['https://a.com/about'],
                1,
            ),
        ).toEqual(['https://a.com/']);
    });
});

// ──────────────────────────────────────────────
// 3. pageTypeFromPath()
// ──────────────────────────────────────────────
describe('pageTypeFromPath', () => {
    it.each([
        ['/', 'home'],
        ['/homepage', 'home'],
        ['/pricing/', 'pricing'],
        ['/customers', 'customers'],
        ['/customers/shopify', 'case-study'],
        ['/blog/some-post', 'blog-post'],
        ['/blog/2026/05/launch', 'blog-post'],
        ['/release-notes', 'changelog'],
        ['/changelog/2026-05-01', 'changelog'],
        ['/products/payments', 'product-and-features'],
        ['/docs/api/charges', 'docs'],
    ])('guesses %s as %s', (path, type) => {
        expect(pageTypeFromPath(path)).toBe(type);
    });

    it('returns null when unsure', () => {
        expect(pageTypeFromPath('/sessions/2026')).toBeNull();
    });
});

// ──────────────────────────────────────────────
// 4. Locale prefixes
// ──────────────────────────────────────────────
describe('locale prefixes', () => {
    it('reads a locale only from a short first path part', () => {
        expect(localePrefix('/au')).toBe('/au');
        expect(localePrefix('/en-US/')).toBe('/en-us');
        expect(localePrefix('/')).toBe('');
        expect(localePrefix('/pricing')).toBe('');
    });

    it('ranks /au/pricing like /pricing and keeps the home page once', () => {
        const found = [
            'https://stripe.com/au',
            'https://stripe.com/au/newsroom/news/x',
            'https://stripe.com/au/pricing',
            'https://stripe.com/au/enterprise',
        ];

        expect(
            pickPagesToCapture(['https://stripe.com/'], found, 8, '/au'),
        ).toEqual([
            'https://stripe.com/',
            'https://stripe.com/au/pricing',
            'https://stripe.com/au/enterprise',
        ]);
    });

    it('guesses the page type without the locale', () => {
        expect(pageTypeFromPath('https://stripe.com/au/pricing', '/au')).toBe(
            'pricing',
        );
        expect(pageTypeFromPath('https://stripe.com/au', '/au')).toBe('home');
    });
});

describe('pickPagesToCapture with a main navigation', () => {
    it('takes every navigation page in menu order, past the old limit of 8', () => {
        // Arrange - Stripe-like menu: products, solutions, pricing, plus noise
        const nav = [
            'https://stripe.com/payments',
            'https://stripe.com/billing',
            'https://stripe.com/connect',
            'https://stripe.com/radar',
            'https://stripe.com/terminal',
            'https://stripe.com/issuing',
            'https://stripe.com/treasury',
            'https://stripe.com/tax',
            'https://stripe.com/enterprise',
            'https://stripe.com/pricing',
            'https://stripe.com/login',
            'https://stripe.com/',
            'https://stripe.com/customers/shopify/story',
            'https://stripe.com/payments',
        ];

        // Act
        const urls = pickPagesToCapture(
            ['https://stripe.com/'],
            [],
            25,
            '',
            nav,
        );

        // Assert - home, key pages (pricing, enterprise), then the rest of
        // the menu in order; login, home again, deep path and duplicate dropped
        expect(urls).toEqual([
            'https://stripe.com/',
            'https://stripe.com/pricing',
            'https://stripe.com/enterprise',
            ...nav.slice(0, 8),
        ]);
    });

    it('stops at the safety cap', () => {
        const nav = Array.from({ length: 40 }, (_, i) => `https://a.com/p${i}`);

        expect(
            pickPagesToCapture(['https://a.com/'], [], 25, '', nav),
        ).toHaveLength(25);
    });

    it('falls back to ranked links when the site has no usable navigation', () => {
        const found = ['https://a.com/blog/post', 'https://a.com/pricing'];

        expect(
            pickPagesToCapture(['https://a.com/'], found, 25, '', [
                'https://a.com/login',
            ]),
        ).toEqual(['https://a.com/', 'https://a.com/pricing']);
    });

    it('never picks a page the server already has', () => {
        const nav = [
            'https://stripe.com/au/pricing',
            'https://stripe.com/au/billing',
        ];

        expect(
            pickPagesToCapture([], [], 25, '/au', nav, ['/au/pricing']),
        ).toEqual(['https://stripe.com/au/billing']);
    });

    it('compares navigation paths without the locale', () => {
        const nav = ['https://stripe.com/au', 'https://stripe.com/au/billing'];

        expect(
            pickPagesToCapture(['https://stripe.com/au'], [], 25, '/au', nav),
        ).toEqual(['https://stripe.com/au', 'https://stripe.com/au/billing']);
    });
});

// ──────────────────────────────────────────────
// 5. homeUrlFor()
// ──────────────────────────────────────────────
describe('homeUrlFor', () => {
    it('uses the home page when it is queued', () => {
        const known = ['https://a.com/pricing', 'https://a.com/'];

        expect(homeUrlFor(known, 'a.com')).toBe('https://a.com/');
    });

    it('never starts on another queued page', () => {
        const known = ['https://framer.com/enterprise'];

        expect(homeUrlFor(known, 'framer.com')).toBe('https://framer.com/');
    });
});

// ──────────────────────────────────────────────
// 6. withTrailingSlash()
// ──────────────────────────────────────────────
describe('withTrailingSlash', () => {
    it('adds the final slash', () => {
        expect(withTrailingSlash('https://framer.com/blog/harness-2')).toBe(
            'https://framer.com/blog/harness-2/',
        );
    });

    it('leaves a slashed address alone', () => {
        expect(withTrailingSlash('https://a.com/')).toBe('https://a.com/');
    });
});

// ──────────────────────────────────────────────
// 7. Webflow page choice
// ──────────────────────────────────────────────
describe('Webflow page choice', () => {
    const w = (path) => `https://webflow.com${path}`;
    const nav = [
        ...Array.from({ length: 12 }, (_, i) => w(`/feature/f${i}`)),
        w('/fr'),
        w('/de'),
        w('/apps'),
    ];
    const footer = [w('/pricing'), w('/customers'), w('/blog')];

    it('takes key pages first, skips language copies, caps feature pages', () => {
        const picked = pickPagesToCapture([w('/')], footer, 25, '', nav);

        expect(picked.slice(0, 4)).toEqual([
            w('/'),
            w('/pricing'),
            w('/customers'),
            w('/blog'),
        ]);
        expect(picked).not.toContain(w('/fr'));
        expect(picked).not.toContain(w('/de'));
        expect(picked.filter((url) => url.includes('/feature/'))).toHaveLength(
            8,
        );
        expect(picked).toContain(w('/apps'));
    });

    it('knows language codes from real pages', () => {
        expect(isLanguageCopy('/fr')).toBe(true);
        expect(isLanguageCopy('/pt-br/pricing')).toBe(true);
        expect(isLanguageCopy('/ai')).toBe(false);
        expect(isLanguageCopy('/go')).toBe(false);
    });

    it('types /feature pages as product and features', () => {
        expect(pageTypeFromPath(w('/feature/cms'))).toBe(
            'product-and-features',
        );
    });
});

describe('Raycast page choice', () => {
    it('skips deep sign-in pages and file downloads from the top bar', () => {
        // Arrange - Raycast's top bar: menu pages, Log in and Download
        const home = 'https://www.raycast.com/';
        const nav = [
            'https://www.raycast.com/store',
            'https://www.raycast.com/pro',
            'https://www.raycast.com/users/sign_in',
            'https://www.raycast.com/download/mac',
        ];

        // Act
        const picked = pickPagesToCapture([home], [], 25, '', nav);

        // Assert - a plain /download page would still be kept
        expect(picked).toEqual([
            home,
            'https://www.raycast.com/store',
            'https://www.raycast.com/pro',
        ]);
        expect(
            pickPagesToCapture([], [], 25, '', ['https://arc.net/download']),
        ).toEqual(['https://arc.net/download']);
    });
});
