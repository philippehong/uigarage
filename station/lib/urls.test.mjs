// @vitest-environment node
/**
 * urls.test
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. cleanPageUrl()       - same-site, clean, no files
 * 2. pickPagesToCapture() - known first, then ranked links
 * 3. pageTypeFromPath()   - slug guesses and nulls
 * 4. Locale prefixes      - stripe.com/au and friends
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import {
    cleanPageUrl,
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
        ['/pricing/', 'pricing'],
        ['/customers', 'customers'],
        ['/customers/shopify', 'case-study'],
        ['/blog/some-post', 'blog-post'],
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
