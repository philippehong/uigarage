// @vitest-environment jsdom
/**
 * measure.test.mjs
 *
 * The in-browser helpers that read links from the home page.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. collectNavLinks() - header and nav links, never the footer
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import { collectNavLinks } from './measure.mjs';

// ──────────────────────────────────────────────
// 1. collectNavLinks()
// ──────────────────────────────────────────────
describe('collectNavLinks', () => {
    it('reads the header and nav, including closed dropdowns, not the footer', () => {
        // Arrange - a mega menu item hidden until hover, and a footer nav
        document.body.innerHTML = `
            <header>
                <a href="https://stripe.com/payments">Payments</a>
                <div hidden><a href="https://stripe.com/billing">Billing</a></div>
            </header>
            <nav aria-label="Secondary"><a href="https://stripe.com/pricing">Pricing</a></nav>
            <main><a href="https://stripe.com/blog/post">A post</a></main>
            <footer><nav><a href="https://stripe.com/legal">Legal</a></nav></footer>
        `;

        // Act + Assert
        expect(collectNavLinks()).toEqual([
            'https://stripe.com/payments',
            'https://stripe.com/billing',
            'https://stripe.com/pricing',
        ]);
    });
});
