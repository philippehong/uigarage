// @vitest-environment node
/**
 * icons.test
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. declaredSize()  - sizes attribute, SVG, conventions
 * 2. rankIcons()     - best first, fallbacks last, no duplicates
 * 3. manifestIcons() - relative to the manifest, monochrome skipped
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import { declaredSize, manifestIcons, rankIcons } from './icons.mjs';

// ──────────────────────────────────────────────
// 1. declaredSize()
// ──────────────────────────────────────────────
describe('declaredSize', () => {
    it('takes the largest declared size', () => {
        expect(
            declaredSize({
                href: '/i.png',
                rel: 'icon',
                sizes: '16x16 192x192 32x32',
            }),
        ).toBe(192);
    });

    it('ranks SVG above any bitmap', () => {
        expect(declaredSize({ href: '/logo.svg', rel: 'icon' })).toBe(1024);
        expect(
            declaredSize({ href: '/i', rel: 'icon', type: 'image/svg+xml' }),
        ).toBe(1024);
    });

    it('uses the conventions when no size is given', () => {
        expect(declaredSize({ href: '/a.png', rel: 'apple-touch-icon' })).toBe(
            180,
        );
        expect(declaredSize({ href: '/favicon.ico', rel: 'icon' })).toBe(16);
        expect(declaredSize({ href: '/f.png', rel: 'shortcut icon' })).toBe(32);
    });
});

// ──────────────────────────────────────────────
// 2. rankIcons()
// ──────────────────────────────────────────────
describe('rankIcons', () => {
    it('puts the biggest icon first and the browser fallbacks last', () => {
        const ranked = rankIcons(
            [
                { href: '/favicon-32.png', rel: 'icon', sizes: '32x32' },
                {
                    href: 'https://cdn.example.com/touch.png',
                    rel: 'apple-touch-icon',
                    sizes: '180x180',
                },
                {
                    href: 'data:image/png;base64,AAAA',
                    rel: 'icon',
                    sizes: '512x512',
                },
            ],
            'https://example.com/en/',
        );

        expect(ranked.map((icon) => icon.url)).toEqual([
            'https://cdn.example.com/touch.png',
            'https://example.com/favicon-32.png',
            'https://example.com/apple-touch-icon.png',
            'https://example.com/favicon.ico',
        ]);
    });

    it('lists each URL once', () => {
        const ranked = rankIcons(
            [{ href: '/favicon.ico', rel: 'icon' }],
            'https://example.com/',
        );

        expect(
            ranked.filter((icon) => icon.url.endsWith('/favicon.ico')),
        ).toHaveLength(1);
    });
});

// ──────────────────────────────────────────────
// 3. manifestIcons()
// ──────────────────────────────────────────────
describe('manifestIcons', () => {
    it('resolves icons against the manifest URL', () => {
        const icons = manifestIcons(
            {
                icons: [
                    {
                        src: 'icons/512.png',
                        sizes: '512x512',
                        type: 'image/png',
                    },
                    {
                        src: 'mono.png',
                        sizes: '512x512',
                        purpose: 'monochrome',
                    },
                ],
            },
            'https://example.com/static/site.webmanifest',
        );

        expect(icons).toEqual([
            {
                href: 'https://example.com/static/icons/512.png',
                rel: 'manifest',
                sizes: '512x512',
                type: 'image/png',
            },
        ]);
    });

    it('returns nothing for a manifest without icons', () => {
        expect(
            manifestIcons({ name: 'x' }, 'https://example.com/m.json'),
        ).toEqual([]);
        expect(manifestIcons(null, 'https://example.com/m.json')).toEqual([]);
    });
});
