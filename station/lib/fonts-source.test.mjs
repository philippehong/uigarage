/**
 * fonts-source tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. sourceOfHost   - known services, unknown hosts
 * 2. googleFamilies - css2 and old API URLs
 * 3. describeFonts  - google, system, single service, self-hosted, icons
 * 4. fallback       - the CSS generic family is passed on (spec 012)
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import {
    describeFonts,
    googleFamilies,
    sourceOfHost,
} from './fonts-source.mjs';

const seen = (family, extra = {}) => ({
    family,
    role: 'body',
    weights: new Set([400]),
    uses: 3,
    webFont: true,
    uncertain: false,
    ...extra,
});

describe('sourceOfHost', () => {
    it('knows the font services', () => {
        expect(sourceOfHost('fonts.googleapis.com')).toBe('google');
        expect(sourceOfHost('fonts.gstatic.com')).toBe('google');
        expect(sourceOfHost('use.typekit.net')).toBe('adobe');
        expect(sourceOfHost('api.fontshare.com')).toBe('fontshare');
        expect(sourceOfHost('fonts.bunny.net')).toBe('bunny');
        expect(sourceOfHost('cdn.example.com')).toBeNull();
    });
});

describe('googleFamilies', () => {
    it('reads css2 and old API family names', () => {
        expect(
            googleFamilies(
                'https://fonts.googleapis.com/css2?family=Inter:wght@400;600&family=DM+Serif+Display',
            ),
        ).toEqual(['Inter', 'DM Serif Display']);
        expect(
            googleFamilies(
                'https://fonts.googleapis.com/css?family=Roboto:400,700|Lato',
            ),
        ).toEqual(['Roboto', 'Lato']);
        expect(
            googleFamilies('https://example.com/a.css?family=Inter'),
        ).toEqual([]);
    });
});

describe('describeFonts', () => {
    it('names Google fonts from the stylesheet URL', () => {
        const [font] = describeFonts({
            seen: [seen('Inter')],
            stylesheets: [
                'https://fonts.googleapis.com/css2?family=Inter:wght@400',
            ],
            fontFiles: ['https://fonts.gstatic.com/s/inter/v1/a.woff2'],
            siteHost: 'example.com',
        });
        expect(font.source).toBe('google');
        expect(font.weights).toEqual([400]);
    });

    it('calls a family with no web face a system font', () => {
        const [font] = describeFonts({
            seen: [seen('Helvetica', { webFont: false })],
            stylesheets: [],
            fontFiles: [],
            siteHost: 'example.com',
        });
        expect(font.source).toBe('system');
    });

    it('uses the only service that loaded fonts', () => {
        const [font] = describeFonts({
            seen: [seen('proxima-nova')],
            stylesheets: ['https://use.typekit.net/abc.css'],
            fontFiles: ['https://use.typekit.net/af/123/l?primer=1'],
            siteHost: 'example.com',
        });
        expect(font.source).toBe('adobe');
    });

    it('calls files from the site or its CDN self-hosted', () => {
        const [font] = describeFonts({
            seen: [seen('Söhne')],
            stylesheets: ['https://stripe.com/a.css'],
            fontFiles: ['https://b.stripecdn.com/fonts/sohne.woff2'],
            siteHost: 'stripe.com',
        });
        expect(font.source).toBe('self_hosted');
        expect(font.file_host).toBe('b.stripecdn.com');
    });

    it('says unknown when a service and own files are both used', () => {
        const [font] = describeFonts({
            seen: [seen('Brand')],
            stylesheets: ['https://use.typekit.net/abc.css'],
            fontFiles: ['https://example.com/brand.woff2'],
            siteHost: 'example.com',
        });
        expect(font.source).toBe('unknown');
    });

    it('drops icon fonts', () => {
        expect(
            describeFonts({
                seen: [seen('Font Awesome 6 Free')],
                stylesheets: [],
                fontFiles: [],
                siteHost: 'example.com',
            }),
        ).toEqual([]);
    });
});

describe('describeFonts fallback', () => {
    it('passes the CSS generic family on, or null when none was seen', () => {
        const fonts = describeFonts({
            seen: [
                seen('Tiempos Headline', { fallback: 'serif' }),
                seen('Graphik'),
            ],
            stylesheets: [],
            fontFiles: ['https://example.com/fonts/a.woff2'],
            siteHost: 'example.com',
        });

        expect(fonts.map((font) => font.fallback)).toEqual(['serif', null]);
    });
});
