// @vitest-environment node
/**
 * details.test.mjs
 *
 * Tests which listing pages the station opens and which article it picks.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. listingsToOpen() - one listing per kind, in priority order
 * 2. pickDetailLink() - first real article under the listing
 * 3. rankDetailLinks() - every candidate, best first, no repeats
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import { listingsToOpen, pickDetailLink, rankDetailLinks } from './details.mjs';

// ──────────────────────────────────────────────
// 1. listingsToOpen()
// ──────────────────────────────────────────────
describe('listingsToOpen', () => {
    it('keeps the first listing of each kind', () => {
        const urls = [
            'https://a.com/pricing',
            'https://a.com/blog',
            'https://a.com/news',
            'https://a.com/customers',
            'https://a.com/changelog',
        ];

        expect(listingsToOpen(urls)).toEqual([
            { kind: 'blog', url: 'https://a.com/blog' },
            { kind: 'customers', url: 'https://a.com/customers' },
            { kind: 'changelog', url: 'https://a.com/changelog' },
        ]);
    });

    it('reads listings under a locale prefix', () => {
        expect(listingsToOpen(['https://stripe.com/au/blog'], '/au')).toEqual([
            { kind: 'blog', url: 'https://stripe.com/au/blog' },
        ]);
    });

    it('ignores pages that are not listings', () => {
        expect(
            listingsToOpen(['https://a.com/blog/post', 'https://a.com/about']),
        ).toEqual([]);
    });
});

// ──────────────────────────────────────────────
// 2. pickDetailLink()
// ──────────────────────────────────────────────
describe('pickDetailLink', () => {
    const listing = 'https://a.com/blog';

    it('picks the first article under the listing', () => {
        const links = [
            'https://a.com/pricing',
            'https://a.com/blog/newest-post',
            'https://a.com/blog/older-post',
        ];

        expect(pickDetailLink(listing, links)).toBe(
            'https://a.com/blog/newest-post',
        );
    });

    it('skips categories, tags, authors and pagination', () => {
        const links = [
            'https://a.com/blog',
            'https://a.com/blog/category/design',
            'https://a.com/blog/tag/ai',
            'https://a.com/blog/author/sam',
            'https://a.com/blog/page/2',
            'https://a.com/blog/2',
            'https://a.com/blog/real-post',
        ];

        expect(pickDetailLink(listing, links)).toBe(
            'https://a.com/blog/real-post',
        );
    });

    it('accepts dated article paths', () => {
        const links = ['https://a.com/blog/2026/05/launch'];

        expect(pickDetailLink(listing, links)).toBe(
            'https://a.com/blog/2026/05/launch',
        );
    });

    it('skips links the caller does not want', () => {
        const links = ['https://a.com/blog/blocked', 'https://a.com/blog/ok'];
        const isWanted = (url, path) => path !== '/blog/blocked';

        expect(pickDetailLink(listing, links, '', isWanted)).toBe(
            'https://a.com/blog/ok',
        );
    });

    it('prefers a several-word slug over a one-word category', () => {
        const links = [
            'https://stripe.com/blog/corporate',
            'https://stripe.com/blog/how-we-ship-payments',
        ];

        expect(pickDetailLink('https://stripe.com/blog', links)).toBe(
            'https://stripe.com/blog/how-we-ship-payments',
        );
    });

    it('falls back to a one-word slug when it is the only one', () => {
        const links = ['https://a.com/customers/ramp'];

        expect(pickDetailLink('https://a.com/customers', links)).toBe(
            'https://a.com/customers/ramp',
        );
    });

    it('returns null when the listing has no article links', () => {
        expect(pickDetailLink(listing, ['https://a.com/about'])).toBeNull();
    });

    it('does not take a sibling path that only starts the same', () => {
        expect(
            pickDetailLink(listing, ['https://a.com/blogging-tips']),
        ).toBeNull();
    });
});

// ──────────────────────────────────────────────
// 3. rankDetailLinks()
// ──────────────────────────────────────────────
describe('rankDetailLinks', () => {
    it('lists several-word slugs first, then the rest, once each', () => {
        const links = [
            'https://a.com/blog/product',
            'https://a.com/blog/harness-2',
            'https://a.com/blog/new-launch',
            'https://a.com/blog/harness-2',
        ];

        expect(rankDetailLinks('https://a.com/blog', links)).toEqual([
            'https://a.com/blog/harness-2',
            'https://a.com/blog/new-launch',
            'https://a.com/blog/product',
        ]);
    });
});
