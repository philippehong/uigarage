/**
 * text.test.mjs
 *
 * The section text sent for search.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. sectionText() - spaces, repeats, cap
 * 2. joinText()    - merged sections
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import { joinText, MAX_TEXT, sectionText } from './text.mjs';

// ──────────────────────────────────────────────
// 1. sectionText()
// ──────────────────────────────────────────────
describe('sectionText', () => {
    it('joins the parts and collapses spaces', () => {
        expect(sectionText(['Simple\n  pricing', 'Team photo', null, ''])).toBe(
            'Simple pricing Team photo',
        );
    });

    it('skips a label the text already shows', () => {
        expect(
            sectionText(['Log in to your account', 'log in', 'Search']),
        ).toBe('Log in to your account Search');
    });

    it('caps the text without cutting a word', () => {
        const text = sectionText([Array(2000).fill('word').join(' ')]);

        expect(text.length).toBeLessThanOrEqual(MAX_TEXT);
        expect(text.endsWith('word')).toBe(true);
    });

    it('returns an empty string for nothing', () => {
        expect(sectionText(undefined)).toBe('');
    });
});

// ──────────────────────────────────────────────
// 2. joinText()
// ──────────────────────────────────────────────
describe('joinText', () => {
    it('keeps both halves', () => {
        expect(joinText('Starter plan', 'Business plan')).toBe(
            'Starter plan Business plan',
        );
    });
});
