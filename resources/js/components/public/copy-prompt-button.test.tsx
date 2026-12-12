/**
 * CopyPromptButton tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures - a minimal copy payload
 * 2. Labels   - full pill with text, compact icon-only circle
 * 3. Paywall  - no clean image (free viewer) shows the Pro lock
 * 4. Messages - toast text says where to paste
 * ---------------------------------------------------------
 */

import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import CopyPromptButton, {
    imageMessage,
    isRateLimited,
    PASTE_HINT,
    promptMessage,
} from '@/components/public/copy-prompt-button';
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
describe('CopyPromptButton', () => {
    it('shows its text by default', () => {
        render(
            <CopyPromptButton
                imageUrl="/a.avif"
                payload={payload}
                label="Hero"
            />,
        );

        expect(
            screen.getByRole('button', { name: 'Copy prompt for Hero' })
                .textContent,
        ).toBe('Copy prompt');
    });

    it('is icon-only when compact, but keeps its accessible name', () => {
        render(
            <CopyPromptButton
                imageUrl="/a.avif"
                payload={payload}
                label="Hero"
                compact
            />,
        );

        const button = screen.getByRole('button', {
            name: 'Copy prompt for Hero',
        });
        expect(button.textContent).toBe('');
        expect(button.getAttribute('title')).toBe('Copy prompt');
        expect(button.className).toContain('w-9');
    });
});

// ──────────────────────────────────────────────
// 3. Paywall
// ──────────────────────────────────────────────
describe('CopyPromptButton without a clean image', () => {
    it('still copies for everyone, with no paywall (spec 011)', () => {
        render(
            <CopyPromptButton imageUrl={null} payload={payload} label="Hero" />,
        );

        const button = screen.getByRole('button', { name: /Copy prompt/ });
        expect(button.textContent).not.toContain('(Pro)');
    });

    it('keeps a readable name when compact', () => {
        render(
            <CopyPromptButton
                imageUrl={null}
                payload={payload}
                label="Hero"
                compact
            />,
        );

        expect(
            screen.getByRole('button', { name: /Copy prompt for Hero/ }),
        ).toBeTruthy();
    });
});

// ──────────────────────────────────────────────
// 4. Messages
// ──────────────────────────────────────────────
describe('toast messages', () => {
    it('names where to paste the prompt', () => {
        expect(promptMessage({ status: 'copied' })).toBe('Prompt copied');
        expect(PASTE_HINT).toContain('Claude, ChatGPT, Cursor or v0');
    });

    it('says when a file was downloaded instead', () => {
        expect(
            promptMessage({ status: 'downloaded', reason: 'blocked' }),
        ).toContain('downloaded the prompt');
        expect(
            imageMessage({ status: 'downloaded', reason: 'unsupported' }),
        ).toContain('downloaded the image');
    });
});

// ──────────────────────────────────────────────
// 5. Rate limit (spec 011, FR-002)
// ──────────────────────────────────────────────
describe('isRateLimited', () => {
    it('spots a 429 from the download limit', () => {
        expect(isRateLimited(new Error('Image request failed: 429'))).toBe(
            true,
        );
        expect(isRateLimited(new Error('Image request failed: 500'))).toBe(
            false,
        );
        expect(isRateLimited('nope')).toBe(false);
    });
});
