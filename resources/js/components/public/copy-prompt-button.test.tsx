/**
 * CopyToAiButton tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures - a minimal Copy to AI payload
 * 2. Labels   - full pill with text, compact icon-only circle
 * 3. Paywall  - no clean image (free viewer) shows the Pro lock
 * ---------------------------------------------------------
 */

import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import CopyToAiButton from '@/components/public/copy-to-ai-button';
import type { CopyPayload } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Fixtures
// ──────────────────────────────────────────────
const payload: CopyPayload = {
    uigarage: 'section',
    version: 1,
    website: { name: 'Acme', domain: 'acme.test', industry: null, styles: [] },
    page: { title: 'Home', type: 'Home', url: 'https://acme.test' },
    section: {
        type: 'Hero',
        title: null,
        description: null,
        position: 1,
        layout_notes: null,
        palette: [],
        styles: [],
        keywords: [],
        structured_data: null,
    },
    source: 'https://uigarage.test/sites/acme/home#hero',
    image: { device: 'desktop', width: 1440, height: 800 },
};

// ──────────────────────────────────────────────
// 2. Labels
// ──────────────────────────────────────────────
describe('CopyToAiButton', () => {
    it('shows its text by default', () => {
        render(
            <CopyToAiButton
                imageUrl="/a.avif"
                payload={payload}
                label="Hero"
            />,
        );

        expect(
            screen.getByRole('button', { name: 'Copy Hero to AI' }).textContent,
        ).toBe('Copy to AI');
    });

    it('is icon-only when compact, but keeps its accessible name', () => {
        render(
            <CopyToAiButton
                imageUrl="/a.avif"
                payload={payload}
                label="Hero"
                compact
            />,
        );

        const button = screen.getByRole('button', { name: 'Copy Hero to AI' });
        expect(button.textContent).toBe('');
        expect(button.getAttribute('title')).toBe('Copy to AI');
        expect(button.className).toContain('w-9');
    });
});

// ──────────────────────────────────────────────
// 3. Paywall
// ──────────────────────────────────────────────
describe('CopyToAiButton without a clean image', () => {
    it('shows the Pro lock instead of copying', () => {
        render(
            <CopyToAiButton imageUrl={null} payload={payload} label="Hero" />,
        );

        const button = screen.getByRole('button', { name: /Copy to AI/ });
        expect(button.textContent).toContain('(Pro)');
    });

    it('keeps a readable name when compact', () => {
        render(
            <CopyToAiButton
                imageUrl={null}
                payload={payload}
                label="Hero"
                compact
            />,
        );

        expect(
            screen.getByRole('button', { name: /Copy Hero to AI/ }),
        ).toBeTruthy();
    });
});
