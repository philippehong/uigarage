/**
 * SiteIcon and SiteCard tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. SiteIcon - image, letter fallback, broken image
 * 2. SiteCard - link, icon, page count subtitle
 * ---------------------------------------------------------
 */

import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import SiteCard, { subtitle } from '@/components/public/site-card';
import SiteIcon from '@/components/public/site-icon';
import type { SiteCard as SiteCardData } from '@/types/public';

// ──────────────────────────────────────────────
// 1. SiteIcon
// ──────────────────────────────────────────────
describe('SiteIcon', () => {
    it('shows the stored icon', () => {
        const { container } = render(
            <SiteIcon name="GitHub" icon="/storage/sites/1/icon.png" />,
        );

        expect(
            container
                .querySelector('[data-testid="site-icon-image"]')
                ?.getAttribute('src'),
        ).toBe('/storage/sites/1/icon.png');
    });

    it('shows the first letter when there is no icon', () => {
        render(<SiteIcon name="Stripe" icon={null} />);

        expect(screen.getByTestId('site-icon-letter').textContent).toBe('S');
    });

    it('falls back to the letter when the image fails', () => {
        const { container } = render(
            <SiteIcon name="Stripe" icon="/missing.png" />,
        );

        fireEvent.error(
            container.querySelector('[data-testid="site-icon-image"]')!,
        );

        expect(screen.getByTestId('site-icon-letter')).toBeTruthy();
    });
});

// ──────────────────────────────────────────────
// 2. SiteCard
// ──────────────────────────────────────────────
const site: SiteCardData = {
    id: 1,
    name: 'GitHub',
    domain: 'github.com',
    url: '/sites/github',
    icon: null,
    industry: 'Developer tools',
    pageCount: 8,
    image: { src: '/storage/card.avif', width: 640, height: 480 },
    alt: 'GitHub website',
};

describe('SiteCard', () => {
    it('links to the website page with its name and page count', () => {
        render(<SiteCard site={site} />);

        const link = screen.getByRole('link');
        expect(link.getAttribute('href')).toBe('/sites/github');
        expect(screen.getByText('GitHub')).toBeTruthy();
        expect(screen.getByText('8 pages in Developer tools')).toBeTruthy();
    });

    it('says "1 page" and leaves out a missing industry', () => {
        expect(subtitle({ ...site, pageCount: 1, industry: null })).toBe(
            '1 page',
        );
    });
});
