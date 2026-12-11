/**
 * Site fonts
 *
 * Helpers that let a style guide show a website's text styles in the
 * site's own font, as live text instead of image crops (Philippe,
 * 2026-12-11). Fonts from open font services load from that service;
 * a site's own self-hosted font cannot be loaded from its servers, so
 * the text falls back to a close system font and the page says so.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. fontStylesheet()  - CSS url that loads a font, or null
 * 2. fontStack()       - CSS font-family with a fitting fallback
 * 3. isFallbackFont()  - true when the page cannot show the real font
 * 4. readableOn()      - pick a text colour that reads on a surface
 * 5. Helpers           - slug, luminance, contrast
 * ---------------------------------------------------------
 *
 * Used by: components/public/style-guide/parts.tsx
 */

import type { GuideFont } from '@/types/style-guide';

// ──────────────────────────────────────────────
// 1. fontStylesheet()
// ──────────────────────────────────────────────
// Google Fonts load through Bunny Fonts, a GDPR-friendly mirror of the
// same library. Bunny skips a weight it does not have, where Google
// refuses the whole request, and weights come from the capture.
// Fontshare serves its own CSS. Everything else (self-hosted, Adobe,
// system, unknown) has no public stylesheet we may use.
export function fontStylesheet(font: GuideFont): string | null {
    const weights = [...new Set(font.weights)].sort((a, b) => a - b);
    const list = weights.length > 0 ? weights.join(',') : '400';

    if (font.source === 'google' || font.source === 'bunny') {
        return `https://fonts.bunny.net/css?family=${slugify(font.name)}:${list}&display=swap`;
    }

    if (font.source === 'fontshare') {
        return `https://api.fontshare.com/v2/css?f[]=${slugify(font.name)}@${list}&display=swap`;
    }

    return null;
}

// ──────────────────────────────────────────────
// 2. fontStack()
// ──────────────────────────────────────────────
// The real name comes first, so a visitor who has the font installed
// sees it. Code fonts fall back to a monospace font, everything else
// to Helvetica-like sans, which is the closest common match for most
// brand sans fonts.
export function fontStack(name: string): string {
    const generic = /mono|code|courier/i.test(name)
        ? 'ui-monospace, SFMono-Regular, Menlo, Consolas, monospace'
        : '"Helvetica Neue", Helvetica, Arial, sans-serif';

    return `"${name.replace(/"/g, '')}", ${generic}`;
}

// ──────────────────────────────────────────────
// 3. isFallbackFont()
// ──────────────────────────────────────────────
export function isFallbackFont(font: GuideFont | undefined): boolean {
    if (!font) {
        return true;
    }

    return font.source !== 'system' && fontStylesheet(font) === null;
}

// ──────────────────────────────────────────────
// 4. readableOn()
// ──────────────────────────────────────────────
// A text style's colour is drawn on the site's main surface. A white
// heading from a dark hero would vanish on a white surface, so the
// first candidate with 3:1 contrast wins (large text needs 3:1).
export function readableOn(
    surface: string,
    candidates: (string | null | undefined)[],
): string {
    for (const color of candidates) {
        if (color && contrast(color, surface) >= 3) {
            return color;
        }
    }

    return luminance(surface) > 0.4 ? '#16150F' : '#FFFFFF';
}

// ──────────────────────────────────────────────
// 5. Helpers
// ──────────────────────────────────────────────
function slugify(name: string): string {
    return name
        .toLowerCase()
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-|-$/g, '');
}

// Relative luminance from WCAG. Accepts #RGB and #RRGGBB; anything else
// counts as mid grey so it never wins or loses by accident.
export function luminance(hex: string): number {
    const match = /^#?([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(hex.trim());
    if (!match) {
        return 0.5;
    }
    const full =
        match[1].length === 3
            ? match[1]
                  .split('')
                  .map((c) => c + c)
                  .join('')
            : match[1];
    const channels = [0, 2, 4].map((i) => {
        const value = parseInt(full.slice(i, i + 2), 16) / 255;

        return value <= 0.03928
            ? value / 12.92
            : Math.pow((value + 0.055) / 1.055, 2.4);
    });

    return 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2];
}

export function contrast(a: string, b: string): number {
    const [light, dark] = [luminance(a), luminance(b)].sort((x, y) => y - x);

    return (light + 0.05) / (dark + 0.05);
}
