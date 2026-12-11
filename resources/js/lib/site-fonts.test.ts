/**
 * Site fonts tests
 *
 * Checks which fonts load from a font service, the fallback stacks and
 * the colour picked for text on a site's surface.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. fontStylesheet - Google via Bunny, Fontshare, self-hosted
 * 2. fontStack      - sans and mono fallbacks
 * 3. readableOn     - skips colours that vanish on the surface
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import type { GuideFont } from '@/types/style-guide';
import {
    contrast,
    fontStack,
    fontStylesheet,
    isFallbackFont,
    readableOn,
} from './site-fonts';

const font = (over: Partial<GuideFont>): GuideFont => ({
    name: 'Inter',
    slug: 'inter',
    source: 'google',
    source_url: null,
    roles: [],
    weights: [600, 400, 400],
    ...over,
});

// ──────────────────────────────────────────────
// 1. fontStylesheet
// ──────────────────────────────────────────────
describe('fontStylesheet', () => {
    it('loads Google fonts through Bunny with sorted weights', () => {
        expect(fontStylesheet(font({ name: 'Source Code Pro' }))).toBe(
            'https://fonts.bunny.net/css?family=source-code-pro:400,600&display=swap',
        );
    });

    it('loads Fontshare fonts from Fontshare', () => {
        expect(
            fontStylesheet(
                font({
                    name: 'General Sans',
                    source: 'fontshare',
                    weights: [],
                }),
            ),
        ).toBe(
            'https://api.fontshare.com/v2/css?f[]=general-sans@400&display=swap',
        );
    });

    it('has no stylesheet for a self-hosted font', () => {
        const sohne = font({ name: 'Söhne', source: 'self_hosted' });

        expect(fontStylesheet(sohne)).toBeNull();
        expect(isFallbackFont(sohne)).toBe(true);
        expect(isFallbackFont(font({ source: 'system' }))).toBe(false);
    });
});

// ──────────────────────────────────────────────
// 2. fontStack
// ──────────────────────────────────────────────
describe('fontStack', () => {
    it('falls back to sans or mono', () => {
        expect(fontStack('Söhne')).toMatch(/^"Söhne", "Helvetica Neue"/);
        expect(fontStack('JetBrains Mono')).toMatch(/monospace$/);
    });
});

// ──────────────────────────────────────────────
// 3. readableOn
// ──────────────────────────────────────────────
describe('readableOn', () => {
    it('skips a white heading on a white surface', () => {
        expect(readableOn('#FFFFFF', ['#FFFFFF', '#0A2540'])).toBe('#0A2540');
        expect(readableOn('#FFFFFF', [null])).toBe('#16150F');
        expect(readableOn('#000000', [null])).toBe('#FFFFFF');
        expect(contrast('#000000', '#FFFFFF')).toBeCloseTo(21, 0);
    });
});
