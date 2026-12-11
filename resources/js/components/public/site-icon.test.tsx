/**
 * SiteIcon and SiteCard tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. SiteIcon - the image when there is one, the letter otherwise
 * 2. SiteCard - link, cover, subtitle wording
 * ---------------------------------------------------------
 */

import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import SiteCard, { subtitle } from '@/components/public/site-card';
import SiteIcon from '@/components/public/site-icon';
import type { SiteCard as SiteCardData } from '@/types/public';

// ──────────────────────────────────────────────
// 1. SiteIcon
// ──────────────────────────────────────────────
describe('SiteIcon', () => {
    it('shows the icon image, hidden from screen readers', () => {
        const { container } = render(
            <SiteIcon name="GitHub" icon="/storage/sites/6/icon.png" />,
        );

        const img = container.querySelector('img');
        expect(img?.getAttribute('src')).toBe('/storage/sites/6/icon.png');
        expect(img?.getAttribute('alt')).toBe('');
    });

    it('falls back to the first letter', () => {
        const { container } = render(<SiteIcon name="stripe" icon={null} />);

        expect(container.querySelector('img')).toBeNull();
        expect(container.textContent).toBe('s');
    });
});

// ──────────────────────────────────────────────
// 2. SiteCard
// ──────────────────────────────────────────────
const site: SiteCardData = {
    id: 6,
    name: 'GitHub',
    domain: 'github.com',
    url: '/sites/github',
    icon: '/storage/sites/6/icon.png',
    industry: 'Developer tools',
    pages: 4,
    image: { src: '/storage/card.webp', width: 640, height: 480 },
};

describe('SiteCard', () => {
    it('links to the website with its cover and details', () => {
        render(<SiteCard site={site} />);

        const link = screen.getByRole('link');
        expect(link.getAttribute('href')).toBe('/sites/github');
        expect(screen.getByAltText('GitHub website')).toBeTruthy();
        expect(screen.getByText('Developer tools, 4 pages')).toBeTruthy();
    });

    it('words the subtitle for one page and no industry', () => {
        expect(subtitle({ ...site, pages: 1, industry: null })).toBe('1 page');
    });

    it('shows a placeholder until the cover exists', () => {
        render(<SiteCard site={{ ...site, image: null }} />);

        expect(screen.getByText('Preview coming soon')).toBeTruthy();
    });
});
