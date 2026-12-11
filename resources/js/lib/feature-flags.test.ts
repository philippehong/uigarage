/**
 * feature-flags tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. isFlagOn - on, off, and missing prop reads as off
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import { isFlagOn } from './feature-flags';

describe('isFlagOn', () => {
    it('is on only when the server listed the flag', () => {
        expect(isFlagOn(['style-guides'], 'style-guides')).toBe(true);
        expect(isFlagOn([], 'style-guides')).toBe(false);
    });

    it('reads a missing prop as off', () => {
        expect(isFlagOn(undefined, 'style-guides')).toBe(false);
    });
});
