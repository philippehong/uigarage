/**
 * search-api tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. filterParams()    - server query string
 * 2. resultsHref()     - the /pages link
 * 3. tokensFromProps() - /pages filters back into pills
 * 4. addToken()        - one word, no duplicates
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import {
    addToken,
    filterParams,
    removeToken,
    resultsHref,
    tokensFromProps,
} from './search-api';
import type { SearchToken } from './search-api';

const tokens: SearchToken[] = [
    { type: 'site', value: 'stripe', label: 'Stripe' },
    { type: 'color', value: 'blue', label: 'Blue', swatch: 'sw-blue' },
    { type: 'color', value: 'green', label: 'Green', swatch: 'sw-green' },
    { type: 'text', value: 'free trial', label: 'free trial' },
];

// ──────────────────────────────────────────────
// 1. filterParams()
// ──────────────────────────────────────────────
describe('filterParams', () => {
    it('writes comma lists, the word as q and the device', () => {
        expect(filterParams(tokens, 'mobile').toString()).toBe(
            'color=blue%2Cgreen&site=stripe&q=free+trial&device=mobile',
        );
    });

    it('is empty with nothing picked', () => {
        expect(filterParams([], null).toString()).toBe('');
    });
});

// ──────────────────────────────────────────────
// 2. resultsHref()
// ──────────────────────────────────────────────
describe('resultsHref', () => {
    it('matches the filter bar links', () => {
        expect(resultsHref(tokens, 'tablet')).toBe(
            '/pages?color=blue,green&site=stripe&q=free%20trial&device=tablet',
        );
    });

    it('puts one page type in the path', () => {
        expect(
            resultsHref(
                [{ type: 'type', value: 'pricing', label: 'Pricing' }],
                null,
            ),
        ).toBe('/pages/pricing');
    });
});

// ──────────────────────────────────────────────
// 3. tokensFromProps()
// ──────────────────────────────────────────────
describe('tokensFromProps', () => {
    it('turns picked filters and the word into pills, with swatches', () => {
        expect(
            tokensFromProps(
                {
                    type: [],
                    industry: [],
                    style: [],
                    color: [{ slug: 'blue', name: 'Blue' }],
                    section: [{ slug: 'hero', name: 'Hero' }],
                },
                'pricing',
                [{ slug: 'blue', name: 'Blue', count: 3, swatch: 'sw-blue' }],
            ),
        ).toEqual([
            { type: 'text', value: 'pricing', label: 'pricing' },
            { type: 'color', value: 'blue', label: 'Blue', swatch: 'sw-blue' },
            { type: 'section', value: 'hero', label: 'Hero', swatch: null },
        ]);
    });
});

// ──────────────────────────────────────────────
// 4. addToken() / removeToken()
// ──────────────────────────────────────────────
describe('addToken', () => {
    it('replaces the word instead of adding a second one', () => {
        const next = addToken(tokens, {
            type: 'text',
            value: 'demo',
            label: 'demo',
        });

        expect(next.filter((token) => token.type === 'text')).toEqual([
            { type: 'text', value: 'demo', label: 'demo' },
        ]);
    });

    it('adds a value once', () => {
        expect(addToken(tokens, tokens[0])).toBe(tokens);
    });

    it('removes only the matching value', () => {
        expect(
            removeToken(tokens, tokens[1]).map((token) => token.value),
        ).toEqual(['stripe', 'green', 'free trial']);
    });
});
