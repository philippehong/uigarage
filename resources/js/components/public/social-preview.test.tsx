/**
 * SocialPreview tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Download link  - saves the share image under a site name
 * 2. shareImageName - file name rules
 * ---------------------------------------------------------
 */

import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import SocialPreview, {
    shareImageName,
} from '@/components/public/social-preview';

// ──────────────────────────────────────────────
// 1. Download link
// ──────────────────────────────────────────────
describe('SocialPreview download', () => {
    it('offers a download link for the share image', () => {
        render(
            <SocialPreview
                social={{
                    image: {
                        src: '/storage/sites/stripe/og.avif',
                        width: 1200,
                        height: 630,
                    },
                    title: 'Stripe',
                    description: null,
                    domain: 'stripe.com',
                }}
            />,
        );

        const link = screen.getByRole('link', {
            name: 'Download share image',
        });
        expect(link.getAttribute('href')).toBe('/storage/sites/stripe/og.avif');
        expect(link.getAttribute('download')).toBe(
            'stripe-com-share-image.avif',
        );
    });

    it('shows no download link when there is no image', () => {
        render(
            <SocialPreview
                social={{
                    image: null,
                    title: 'Stripe',
                    description: 'Payments',
                    domain: 'stripe.com',
                }}
            />,
        );

        expect(
            screen.queryByRole('link', { name: 'Download share image' }),
        ).toBeNull();
    });
});

// ──────────────────────────────────────────────
// 2. shareImageName
// ──────────────────────────────────────────────
describe('shareImageName', () => {
    it('keeps the extension and drops a query string', () => {
        expect(shareImageName('Linear.app', 'https://x.test/og.webp?v=2')).toBe(
            'linear-app-share-image.webp',
        );
    });
});
