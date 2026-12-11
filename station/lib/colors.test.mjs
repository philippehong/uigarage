// @vitest-environment node
/**
 * colors.test
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. parseCssColor() - rgb, rgba, hex, unknown
 * 2. hueBucket()     - neutrals and hues
 * 3. toneOf()        - light and dark
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import { hueBucket, parseCssColor, toHex, toneOf } from './colors.mjs';

// ──────────────────────────────────────────────
// 1. parseCssColor()
// ──────────────────────────────────────────────
describe('parseCssColor', () => {
    it('reads the formats getComputedStyle returns', () => {
        expect(parseCssColor('rgb(10, 20, 30)')).toEqual({
            r: 10,
            g: 20,
            b: 30,
            a: 1,
        });
        expect(parseCssColor('rgba(10, 20, 30, 0.5)')).toEqual({
            r: 10,
            g: 20,
            b: 30,
            a: 0.5,
        });
        expect(parseCssColor('rgb(10 20 30 / 50%)')).toEqual({
            r: 10,
            g: 20,
            b: 30,
            a: 0.5,
        });
    });

    it('reads hex and gives null for anything else', () => {
        expect(parseCssColor('#635bff')).toEqual({
            r: 99,
            g: 91,
            b: 255,
            a: 1,
        });
        expect(parseCssColor('oklch(0.6 0.2 270)')).toBeNull();
        expect(parseCssColor(undefined)).toBeNull();
    });

    it('turns a colour back into hex', () => {
        expect(toHex({ r: 99, g: 91, b: 255 })).toBe('#635bff');
    });
});

// ──────────────────────────────────────────────
// 2. hueBucket()
// ──────────────────────────────────────────────
describe('hueBucket', () => {
    it.each([
        ['#ffffff', 'white'],
        ['#000000', 'black'],
        ['#808080', 'gray'],
        ['#e53935', 'red'],
        ['#fb8c00', 'orange'],
        ['#fdd835', 'yellow'],
        ['#43a047', 'green'],
        ['#00acc1', 'teal'],
        ['#1e88e5', 'blue'],
        ['#635bff', 'blue'],
        ['#8e24aa', 'purple'],
        ['#d81b60', 'pink'],
        ['#5d3a1a', 'brown'],
    ])('puts %s in %s', (hex, bucket) => {
        expect(hueBucket(parseCssColor(hex))).toBe(bucket);
    });
});

// ──────────────────────────────────────────────
// 3. toneOf()
// ──────────────────────────────────────────────
describe('toneOf', () => {
    it('calls a navy background dark and a white one light', () => {
        expect(toneOf(parseCssColor('#0a2540'))).toBe('dark');
        expect(toneOf(parseCssColor('#ffffff'))).toBe('light');
    });
});
