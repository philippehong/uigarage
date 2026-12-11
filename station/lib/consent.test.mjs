// @vitest-environment node
/**
 * consent.test.mjs
 *
 * Tests how consent.mjs reads autoconsent's messages, without a browser.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. CONSENT_CONFIG  - always opts out
 * 2. recordMessage() - detection, result, errors
 * 3. consentSummary() - none_found, pending, rejected
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import {
    CONSENT_CONFIG,
    consentSummary,
    newConsentState,
    recordMessage,
} from './consent.mjs';

// ──────────────────────────────────────────────
// 1. CONSENT_CONFIG
// ──────────────────────────────────────────────
describe('CONSENT_CONFIG', () => {
    it('rejects rather than accepts', () => {
        expect(CONSENT_CONFIG.autoAction).toBe('optOut');
        expect(CONSENT_CONFIG.heuristicMode).toBe('reject');
    });
});

// ──────────────────────────────────────────────
// 2. recordMessage()
// ──────────────────────────────────────────────
describe('recordMessage', () => {
    it('keeps the first consent manager it detects', () => {
        const state = newConsentState();

        recordMessage(state, { type: 'cmpDetected', cmp: 'onetrust' });
        recordMessage(state, { type: 'popupFound', cmp: 'other' });

        expect(state.detected).toBe('onetrust');
        expect(state.popupFound).toBe(true);
    });

    it('records the opt-out result and the end', () => {
        const state = newConsentState();

        recordMessage(state, { type: 'optOutResult', result: false });
        recordMessage(state, { type: 'autoconsentDone' });

        expect(state.result).toBe('failed');
        expect(state.done).toBe(true);
    });

    it('keeps short error texts', () => {
        const state = newConsentState();

        recordMessage(state, {
            type: 'autoconsentError',
            details: { msg: 'x'.repeat(500) },
        });

        expect(state.errors[0]).toHaveLength(200);
    });
});

// ──────────────────────────────────────────────
// 3. consentSummary()
// ──────────────────────────────────────────────
describe('consentSummary', () => {
    it('says none_found when no pop-up was seen', () => {
        expect(consentSummary(newConsentState()).result).toBe('none_found');
    });

    it('says pending when a pop-up was found but not answered', () => {
        const state = recordMessage(newConsentState(), {
            type: 'cmpDetected',
            cmp: 'didomi',
        });

        expect(consentSummary(state)).toMatchObject({
            cmp: 'didomi',
            result: 'pending',
        });
    });

    it('says rejected after a successful opt-out', () => {
        const state = recordMessage(newConsentState(), {
            type: 'optOutResult',
            result: true,
        });

        expect(consentSummary(state).result).toBe('rejected');
    });
});
