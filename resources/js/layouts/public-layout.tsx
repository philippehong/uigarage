/**
 * PublicLayout
 *
 * The frame of public pages: sticky top bar with the logo and main
 * links, the page in a centered container, and a quiet footer. It also
 * holds the global search dialog (spec 005), opened from the top bar,
 * the home hero, Cmd K or "/".
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. PublicLayout - search provider, header, main, footer
 * 2. TopBar       - logo, nav, search trigger, account link
 * ---------------------------------------------------------
 *
 * Used by: app.tsx for home, pages/* and sites/*
 */

import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import GlobalSearchProvider, {
    SearchTrigger,
} from '@/components/public/global-search/search-provider';

// ──────────────────────────────────────────────
// 1. PublicLayout
// ──────────────────────────────────────────────
export default function PublicLayout({ children }: { children: ReactNode }) {
    return (
        <GlobalSearchProvider>
            <div className="min-h-screen bg-bg text-ink">
                <a
                    href="#main"
                    className="sr-only rounded-pill bg-surface px-4 py-2 text-label focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50"
                >
                    Skip to content
                </a>
                <TopBar />
                <main id="main" className="mx-auto max-w-page px-6 pt-8 pb-16">
                    {children}
                </main>
                <footer className="mx-auto max-w-page px-6 text-small text-ink-subtle">
                    <p className="border-t border-line py-8">
                        UI Garage. Screenshots belong to their owners.
                    </p>
                </footer>
            </div>
        </GlobalSearchProvider>
    );
}

// ──────────────────────────────────────────────
// 2. TopBar
// ──────────────────────────────────────────────
// Signed-in people get a link to their account instead of Log in. The
// search trigger sits in the bar on every page but home, which has its
// own big one. On phones it drops to a second row so it stays usable.
function TopBar() {
    const { auth } = usePage().props;
    const showSearch = usePage().url.split('?')[0] !== '/';

    return (
        <header className="sticky top-0 z-40 border-b border-line bg-bg/90 backdrop-blur">
            <div className="mx-auto flex h-16 max-w-page items-center gap-4 px-6 sm:gap-6">
                <Link
                    href="/"
                    aria-label="UI Garage home"
                    className="rounded-pill text-h3 text-ink"
                >
                    UIGarage
                </Link>
                <nav aria-label="Main" className="flex items-center gap-4">
                    <Link
                        href="/pages"
                        className="rounded-pill text-label text-ink-muted hover:text-ink"
                    >
                        Pages
                    </Link>
                    <Link
                        href="/sites"
                        className="rounded-pill text-label text-ink-muted hover:text-ink"
                    >
                        Sites
                    </Link>
                </nav>
                <span className="flex-1" />
                {showSearch ? (
                    <SearchTrigger className="hidden max-w-sm sm:flex" />
                ) : null}
                {auth.user ? (
                    <Link
                        href="/dashboard"
                        className="shrink-0 rounded-pill px-4 py-2 text-label whitespace-nowrap text-ink hover:bg-surface-muted"
                    >
                        Account
                    </Link>
                ) : (
                    <Link
                        href="/login"
                        className="shrink-0 rounded-pill px-4 py-2 text-label whitespace-nowrap text-ink hover:bg-surface-muted"
                    >
                        Log in
                    </Link>
                )}
            </div>
            {showSearch ? (
                <div className="px-6 pb-3 sm:hidden">
                    <SearchTrigger />
                </div>
            ) : null}
        </header>
    );
}
