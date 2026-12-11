/**
 * SectionStyleCard tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures - a measured section style
 * 2. Values   - fonts, sizes, swatches with hex, shadows
 * 3. Pro      - copy buttons write the clipboard and toast
 * 4. Others   - the Pro lock instead of copy buttons
 * 5. Button   - opens the card in a sheet
 * ---------------------------------------------------------
 */

import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { toast } from 'sonner';
import { describe, expect, it, vi } from 'vitest';
import SectionStyleButton, {
    StyleCard,
} from '@/components/public/section-style-card';
import type { SectionStyle } from '@/types/public';

vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));
// The paywall reads the pro-billing flag from the shared props.
vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    usePage: () => ({ props: { active_flags: ['pro-billing'] } }),
}));

// ──────────────────────────────────────────────
// 1. Fixtures
// ──────────────────────────────────────────────
const style: SectionStyle = {
    fonts: ['Inter'],
    sizes: [48, 16],
    weights: [400, 700],
    colors: ['#0a2540'],
    surfaces: ['#ffffff'],
    gaps: [24],
    radii: [8, 9999],
    shadows: ['0 1px 2px #00000014'],
    exports: null,
};

// ──────────────────────────────────────────────
// 2. Values
// ──────────────────────────────────────────────
describe('StyleCard values', () => {
    it('shows every measured value as text', () => {
        render(<StyleCard style={style} />);

        expect(screen.getByText('Inter')).toBeTruthy();
        expect(screen.getByText('48px')).toBeTruthy();
        expect(screen.getByText('700')).toBeTruthy();
        expect(screen.getByText('#0a2540')).toBeTruthy();
        expect(screen.getByText('radius pill')).toBeTruthy();
        expect(screen.getByText('gap 24px')).toBeTruthy();
        expect(screen.getByText('0 1px 2px #00000014')).toBeTruthy();
    });

    it('leaves out empty groups', () => {
        render(<StyleCard style={{ ...style, shadows: [], fonts: [] }} />);

        expect(screen.queryByText('Shadows')).toBeNull();
        expect(screen.queryByText('Fonts')).toBeNull();
    });
});

// ──────────────────────────────────────────────
// 3. Pro
// ──────────────────────────────────────────────
describe('StyleCard for Pro', () => {
    it('copies the CSS variables and confirms with a toast', async () => {
        const writeText = vi.fn().mockResolvedValue(undefined);
        Object.assign(navigator, { clipboard: { writeText } });
        render(
            <StyleCard
                style={{
                    ...style,
                    exports: {
                        css: ':root { --font-1: x; }',
                        tailwind: '@theme {}',
                    },
                }}
            />,
        );

        fireEvent.click(screen.getByText('Copy as CSS variables'));

        await waitFor(() =>
            expect(toast.success).toHaveBeenCalledWith('Copied CSS variables'),
        );
        expect(writeText).toHaveBeenCalledWith(':root { --font-1: x; }');
        expect(screen.queryByText('Pro is coming soon')).toBeNull();
    });
});

// ──────────────────────────────────────────────
// 4. Others
// ──────────────────────────────────────────────
describe('StyleCard for others', () => {
    it('shows locked copy buttons that open the paywall', async () => {
        render(<StyleCard style={style} />);

        const locked = screen.getByRole('button', {
            name: /Copy as CSS variables/,
        });
        fireEvent.click(locked);

        expect(
            await screen.findByText('Copying styles is a Pro feature'),
        ).toBeTruthy();
    });
});

// ──────────────────────────────────────────────
// 5. Button
// ──────────────────────────────────────────────
describe('SectionStyleButton', () => {
    it('opens the card for the section', async () => {
        render(<SectionStyleButton style={style} label="Hero" />);

        fireEvent.click(screen.getByRole('button', { name: 'Style of Hero' }));

        expect(await screen.findByText('Style of Hero')).toBeTruthy();
        expect(screen.getByText('#ffffff')).toBeTruthy();
    });
});
