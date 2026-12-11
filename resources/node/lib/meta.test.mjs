/**
 * meta tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. parseMeta() - tags, fallbacks, entities, absolute URLs, empty values
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import { parseMeta } from './meta.mjs';

// ──────────────────────────────────────────────
// 1. parseMeta()
// ──────────────────────────────────────────────
describe('parseMeta', () => {
    it('reads description, Open Graph tags, title and h1', () => {
        const html = `<html><head><title>Pricing &amp; plans | Acme</title>
            <meta name="description" content="Simple pricing for teams.">
            <meta property="og:title" content='Acme pricing'>
            <meta property="og:description" content="Plans &quot;for all&quot;">
            <meta property="og:image" content="/og/pricing.png">
            </head><body><h1 class="x">Plans <span>for</span> everyone</h1></body></html>`;

        expect(parseMeta(html, 'https://acme.com/pricing')).toEqual({
            description: 'Simple pricing for teams.',
            og_title: 'Acme pricing',
            og_description: 'Plans "for all"',
            og_image: 'https://acme.com/og/pricing.png',
            title: 'Pricing & plans | Acme',
            h1: 'Plans for everyone',
        });
    });

    it('falls back to the Twitter image and keeps the first value', () => {
        const html = `<meta name="twitter:image" content="https://cdn.acme.com/t.png">
            <meta name="description" content="First"><meta name="description" content="Second">`;

        const meta = parseMeta(html, 'https://acme.com/');
        expect(meta.og_image).toBe('https://cdn.acme.com/t.png');
        expect(meta.description).toBe('First');
    });

    it('returns null for missing or empty values and bad image links', () => {
        const meta = parseMeta(
            '<meta name="description" content="  "><meta property="og:image" content="javascript:alert(1)">',
            'https://acme.com/',
        );

        expect(meta).toEqual({
            description: null,
            og_title: null,
            og_description: null,
            og_image: null,
            title: null,
            h1: null,
        });
    });
});
