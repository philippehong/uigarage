// @vitest-environment jsdom
/**
 * measure.test.mjs
 *
 * The in-browser helpers that read links from the home page.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. collectNavLinks() - header and nav links, never the footer; the
 *    top bar when the page has no nav tags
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

    it('reads the top bar when the navbar has no nav tags (Raycast)', () => {
        // Arrange - a <div> navbar at the top, a link lower down, a footer
        document.body.innerHTML = `
            <div class="navbar">
                <a href="https://www.raycast.com/pro">Pro</a>
                <a href="https://www.raycast.com/ios">iOS</a>
            </div>
            <main><a href="https://www.raycast.com/blog/post">A post</a></main>
            <footer><a href="https://www.raycast.com/legal">Legal</a></footer>
        `;
        const place = (href, top) => {
            document.querySelector(`a[href="${href}"]`).getBoundingClientRect =
                () => ({ top, bottom: top + 20, width: 40, height: 20 });
        };
        place('https://www.raycast.com/pro', 20);
        place('https://www.raycast.com/ios', 20);
        place('https://www.raycast.com/blog/post', 900);
        place('https://www.raycast.com/legal', 30);

        // Act + Assert - the footer stays out even when placed high
        expect(collectNavLinks()).toEqual([
            'https://www.raycast.com/pro',
            'https://www.raycast.com/ios',
        ]);
    });
});
