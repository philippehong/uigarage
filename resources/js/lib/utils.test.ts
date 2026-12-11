/**
 * utils tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. cn() - keeps our type scale next to a text colour
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import { cn } from '@/lib/utils';

// ──────────────────────────────────────────────
// 1. cn()
// ──────────────────────────────────────────────
describe('cn', () => {
    it('keeps a type scale class next to a text colour', () => {
        expect(cn('text-label', 'text-ink')).toBe('text-label text-ink');
        expect(cn('text-caption text-on-inverse')).toBe(
            'text-caption text-on-inverse',
        );
    });

    it('still lets a later size or colour win', () => {
        expect(cn('text-label', 'text-caption')).toBe('text-caption');
        expect(cn('text-ink', 'text-ink-muted')).toBe('text-ink-muted');
    });
});
