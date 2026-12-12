/**
 * pickLayout
 *
 * Picks the layout for an Inertia page by its component name. Every
 * public page (home, pricing, pages, sites, sections, fonts, pro, saved,
 * mcp) uses the site header and footer; auth pages use AuthLayout; the
 * Account section nests AccountLayout inside the public one. Anything
 * else falls back to the starter kit's AppLayout.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. PUBLIC_PREFIXES - page folders that are part of the public site
 * 2. pickLayout()    - name to layout
 * ---------------------------------------------------------
 *
 * Used by: resources/js/app.tsx
 */

import AccountLayout from '@/layouts/account-layout';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import PublicLayout from '@/layouts/public-layout';

// ──────────────────────────────────────────────
// 1. PUBLIC_PREFIXES
// ──────────────────────────────────────────────
// A new public page folder must be added here, or it renders inside the
// starter kit's sidebar (it happened to sections/ and fonts/, 2026-12-12).
export const PUBLIC_PREFIXES = [
    'pages/',
    'sites/',
    'sections/',
    'fonts/',
    'pro/',
    'saved/',
    'mcp/',
];

const PUBLIC_PAGES = ['home', 'pricing'];

// ──────────────────────────────────────────────
// 2. pickLayout()
// ──────────────────────────────────────────────
export function pickLayout(name: string) {
    if (name.startsWith('auth/')) {
        return AuthLayout;
    }

    if (
        PUBLIC_PAGES.includes(name) ||
        PUBLIC_PREFIXES.some((prefix) => name.startsWith(prefix))
    ) {
        return PublicLayout;
    }

    // The Account section (settings/*) uses the site's own look.
    if (name.startsWith('settings/')) {
        return [PublicLayout, AccountLayout];
    }

    return AppLayout;
}
