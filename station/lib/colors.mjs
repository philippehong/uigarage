/**
 * colors
 *
 * Turns CSS colours read from the page into the colour buckets the server
 * knows (hue: red, blue, gray...; tone: light, dark). A first guess the
 * editor can fix in review.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. parseCssColor() - "rgb(...)" / "rgba(...)" / "#hex" to {r, g, b, a}
 * 2. toHex()         - {r, g, b} to "#rrggbb"
 * 3. hueBucket()     - colour to a hue bucket slug
 * 4. toneOf()        - "light" or "dark" from relative luminance
 * ---------------------------------------------------------
 *
 * Used by: station/lib/sections.mjs
 * Tests: station/lib/colors.test.mjs
 * Bucket slugs: database/seeders/TaxonomySeeder.php (color_buckets)
 */

// ──────────────────────────────────────────────
// 1. parseCssColor()
// ──────────────────────────────────────────────
// getComputedStyle() always answers in rgb()/rgba(), but #hex is accepted
// too so tests stay readable. Anything else (color(), oklch()) returns
// null and the section simply gets no colour guess.
export function parseCssColor(value) {
    const text = String(value ?? '')
        .trim()
        .toLowerCase();

    const rgb = text.match(
        /^rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)(?:[\s,/]+([\d.]+%?))?\s*\)$/,
    );
    if (rgb) {
        let alpha = rgb[4] === undefined ? 1 : parseFloat(rgb[4]);
        if (rgb[4]?.endsWith('%')) {
            alpha = alpha / 100;
        }
        return {
            r: Math.round(+rgb[1]),
            g: Math.round(+rgb[2]),
            b: Math.round(+rgb[3]),
            a: alpha,
        };
    }

    const hex = text.match(/^#([0-9a-f]{6})$/);
    if (hex) {
        const number = parseInt(hex[1], 16);
        return {
            r: (number >> 16) & 255,
            g: (number >> 8) & 255,
            b: number & 255,
            a: 1,
        };
    }

    return null;
}

// ──────────────────────────────────────────────
// 2. toHex()
// ──────────────────────────────────────────────
export function toHex({ r, g, b }) {
    return (
        '#' +
        [r, g, b]
            .map((channel) => channel.toString(16).padStart(2, '0'))
            .join('')
    );
}

// ──────────────────────────────────────────────
// 3. hueBucket()
// ──────────────────────────────────────────────
// Converts to HSL first. Low saturation means a neutral (white, gray,
// black, picked by lightness); otherwise the hue angle picks the bucket.
// Dark oranges read as brown to people, so they get their own bucket.
export function hueBucket({ r, g, b }) {
    const red = r / 255;
    const green = g / 255;
    const blue = b / 255;
    const max = Math.max(red, green, blue);
    const min = Math.min(red, green, blue);
    const lightness = (max + min) / 2;
    const delta = max - min;
    const saturation =
        delta === 0 ? 0 : delta / (1 - Math.abs(2 * lightness - 1));

    if (saturation < 0.15 || delta < 0.06) {
        if (lightness > 0.92) return 'white';
        if (lightness < 0.12) return 'black';
        return 'gray';
    }

    let hue;
    if (max === red) hue = ((green - blue) / delta) % 6;
    else if (max === green) hue = (blue - red) / delta + 2;
    else hue = (red - green) / delta + 4;
    hue = (hue * 60 + 360) % 360;

    if (hue >= 15 && hue < 45 && lightness < 0.35) return 'brown';
    if (hue < 15 || hue >= 345) return 'red';
    if (hue < 40) return 'orange';
    if (hue < 65) return 'yellow';
    if (hue < 160) return 'green';
    if (hue < 195) return 'teal';
    if (hue < 255) return 'blue';
    if (hue < 290) return 'purple';
    return 'pink';
}

// ──────────────────────────────────────────────
// 4. toneOf()
// ──────────────────────────────────────────────
// WCAG relative luminance: a section is "dark" when its background is
// dark enough that white text would be used on it.
export function toneOf({ r, g, b }) {
    const linear = [r, g, b].map((channel) => {
        const value = channel / 255;
        return value <= 0.03928
            ? value / 12.92
            : ((value + 0.055) / 1.055) ** 2.4;
    });
    const luminance =
        0.2126 * linear[0] + 0.7152 * linear[1] + 0.0722 * linear[2];

    return luminance < 0.18 ? 'dark' : 'light';
}
