/**
 * Pricing page tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures       - Inertia mocks, props
 * 2. Plan switch    - yearly first, monthly on click
 * 3. Buttons        - per viewer: sign up, checkout, manage billing
 * ---------------------------------------------------------
 */

import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import Pricing from '@/pages/pricing';

// ──────────────────────────────────────────────
// 1. Fixtures
// ──────────────────────────────────────────────
const { post } = vi.hoisted(() => ({ post: vi.fn() }));

vi.mock('@/components/public/seo', () => ({ default: () => null }));
vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    router: { post },
    Link: ({
        href,
        children,
        ...rest
    }: {
        href: string;
        children: React.ReactNode;
    }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
}));

const prices = {
    monthly: 10,
    yearly: 50,
    yearly_per_month: '4.17',
    yearly_saving_percent: 58,
};
const seo = {
    title: 'Pricing',
    description: '',
    canonical: '',
    noindex: false,
    image: null,
    breadcrumbs: [],
};

beforeEach(() => post.mockReset());

// ──────────────────────────────────────────────
// 2. Plan switch
// ──────────────────────────────────────────────
describe('plan switch', () => {
    it('starts on yearly and switches to monthly', () => {
        render(<Pricing prices={prices} viewer="guest" seo={seo} />);
        expect(screen.getByText('$50')).toBeTruthy();
        expect(screen.getByText(/\$4\.17 a month/)).toBeTruthy();

        fireEvent.click(screen.getByRole('radio', { name: 'Monthly' }));
        expect(screen.getByText('$10')).toBeTruthy();
        expect(
            screen.getByRole('link', { name: 'Start Pro monthly' }),
        ).toBeTruthy();
    });
});

// ──────────────────────────────────────────────
// 3. Buttons
// ──────────────────────────────────────────────
describe('pro button', () => {
    it('sends visitors to sign up', () => {
        render(<Pricing prices={prices} viewer="guest" seo={seo} />);
        expect(
            screen
                .getByRole('link', { name: 'Start Pro yearly' })
                .getAttribute('href'),
        ).toBe('/register');
    });

    it('starts checkout for free members with the chosen plan', () => {
        render(<Pricing prices={prices} viewer="free" seo={seo} />);
        fireEvent.click(
            screen.getByRole('button', { name: 'Start Pro yearly' }),
        );
        expect(post).toHaveBeenCalledWith(
            '/pro/checkout',
            { interval: 'yearly' },
            expect.any(Object),
        );
        expect(screen.getByText('Your plan')).toBeTruthy();
    });

    it('offers billing to Pro members', () => {
        render(<Pricing prices={prices} viewer="pro" seo={seo} />);
        expect(
            screen
                .getByRole('link', { name: 'Manage billing' })
                .getAttribute('href'),
        ).toBe('/settings/billing');
    });
});
