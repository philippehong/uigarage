// @vitest-environment node
/**
 * icons.test
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. iconCandidates()     - link tags, apple touch icon, SVG, manifest URL
 * 2. manifestCandidates() - sizes and relative paths
 * 3. rankCandidates()     - biggest first, ICO last, no duplicates
 * 4. readUpTo()           - keeps the top of a big page
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import {
    iconCandidates,
    manifestCandidates,
    rankCandidates,
    readUpTo,
} from './icons.mjs';

// ──────────────────────────────────────────────
// 1. iconCandidates()
// ──────────────────────────────────────────────
describe('iconCandidates', () => {
    const html = `<head>
        <link rel="icon" href="/favicon-32.png" sizes="32x32">
        <link rel='apple-touch-icon' href='https://cdn.test/touch.png'>
        <link rel="mask-icon" href="/mask.svg">
        <link href="/logo.svg" rel="icon" type="image/svg+xml">
        <link rel="manifest" href="/site.webmanifest">
        <link rel="stylesheet" href="/app.css">
    </head>`;

    // mask-icon is Safari's one-colour pinned tab shape, not a real icon.
    it('reads every kind of icon link and the manifest', () => {
        const { icons, manifest } = iconCandidates(
            html,
            'https://acme.test/en/',
        );

        expect(manifest).toBe('https://acme.test/site.webmanifest');
        expect(icons).toEqual([
            {
                url: 'https://acme.test/favicon-32.png',
                size: 32,
                source: 'icon',
            },
            {
                url: 'https://cdn.test/touch.png',
                size: 180,
                source: 'apple-touch-icon',
            },
            { url: 'https://acme.test/logo.svg', size: 1024, source: 'icon' },
            {
                url: 'https://acme.test/favicon.ico',
                size: 16,
                source: 'favicon.ico',
            },
        ]);
    });

    it('still offers /favicon.ico when the page has no links', () => {
        expect(
            iconCandidates('<html></html>', 'https://acme.test/').icons,
        ).toHaveLength(1);
    });
});

// ──────────────────────────────────────────────
// 2. manifestCandidates()
// ──────────────────────────────────────────────
describe('manifestCandidates', () => {
    it('resolves paths against the manifest and keeps the largest size', () => {
        expect(
            manifestCandidates(
                {
                    icons: [
                        { src: 'icons/512.png', sizes: '512x512' },
                        { src: '/192.png', sizes: '192x192 144x144' },
                        {},
                    ],
                },
                'https://acme.test/static/manifest.json',
            ),
        ).toEqual([
            {
                url: 'https://acme.test/static/icons/512.png',
                size: 512,
                source: 'manifest',
            },
            { url: 'https://acme.test/192.png', size: 192, source: 'manifest' },
        ]);
    });

    it('accepts a manifest with no icons', () => {
        expect(manifestCandidates(null, 'https://acme.test/m.json')).toEqual(
            [],
        );
    });
});

// ──────────────────────────────────────────────
// 3. rankCandidates()
// ──────────────────────────────────────────────
describe('rankCandidates', () => {
    it('puts the biggest first and ICO files last', () => {
        const ranked = rankCandidates([
            { url: 'https://a.test/favicon.ico', size: 64 },
            { url: 'https://a.test/32.png', size: 32 },
            { url: 'https://a.test/512.png', size: 512 },
            { url: 'https://a.test/32.png', size: 32 },
        ]);

        expect(ranked.map((icon) => icon.url)).toEqual([
            'https://a.test/512.png',
            'https://a.test/32.png',
            'https://a.test/favicon.ico',
        ]);
    });
});

// ──────────────────────────────────────────────
// 4. readUpTo()
// ──────────────────────────────────────────────
describe('readUpTo', () => {
    const streamOf = (...parts) =>
        new ReadableStream({
            start(controller) {
                parts.forEach((part) =>
                    controller.enqueue(new TextEncoder().encode(part)),
                );
                controller.close();
            },
        });

    it('keeps the head of a page bigger than the cap', async () => {
        const head = '<head><link rel="icon" href="/i.png"></head>';
        const buffer = await readUpTo(streamOf(head, 'x'.repeat(100)), 50);

        expect(buffer.length).toBe(50);
        expect(buffer.toString()).toContain('rel="icon"');
    });

    it('returns a small page whole', async () => {
        const buffer = await readUpTo(streamOf('<head>', '</head>'), 1000);

        expect(buffer.toString()).toBe('<head></head>');
    });
});
