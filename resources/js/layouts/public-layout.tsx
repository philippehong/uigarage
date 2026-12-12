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
 *    AdminToolbar - staff shortcuts above the public navigation
 * 2. TopBar       - logo, nav, search trigger, Pro badge or Pricing, account link
 * ---------------------------------------------------------
 *
 * Uses: AppLogoIcon for the logo mark in the top bar
 * Used by: app.tsx for home, pages/* and sites/*
 */

import { Link, usePage } from '@inertiajs/react';
import { Bookmark } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { useFlag } from '@/lib/feature-flags';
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
                <AdminToolbar />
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
// Admin toolbar
// ──────────────────────────────────────────────
// Filament uses full-page navigation, so these shortcuts use ordinary links.
function AdminToolbar() {
    const { adminToolbar } = usePage().props;
    if (!adminToolbar) return null;

    const linkStyle =
        'inline-flex min-h-10 items-center rounded-pill px-3 text-caption hover:bg-on-inverse/10 focus-visible:outline-on-inverse';

    return (
        <nav
            aria-label="Admin shortcuts"
            className="bg-inverse text-on-inverse"
        >
            <div className="mx-auto flex max-w-page items-center gap-1 px-6">
                <a className={linkStyle} href={adminToolbar.dashboard}>
                    Admin dashboard
                </a>
                {adminToolbar.edit && (
                    <a className={linkStyle} href={adminToolbar.edit.href}>
                        {adminToolbar.edit.label}
                    </a>
                )}
            </div>
        </nav>
    );
}

// ──────────────────────────────────────────────
// 2. TopBar
// ──────────────────────────────────────────────
// Signed-in people get a link to their account instead of Log in. The
// search trigger stays in the bar on every public page. On phones it
// drops to a second row so it stays usable.
// Pro members see a small Pro badge linking to Billing; everyone else
// gets a Pricing link once the pro-billing flag is on (spec 009, FR-008).
// Signed-in people get a Saved link when the saves flag is on (US3), and
// an MCP link to /mcp-setup when the mcp flag is on (US4).
function TopBar() {
    const { auth } = usePage().props;
    const billingOn = useFlag('pro-billing');
    const savesOn = useFlag('saves');
    const mcpOn = useFlag('mcp');
    const isProMember = auth.plan === 'pro';
    const [scrolled, setScrolled] = useState(false);

    // Also pick up the restored position when a visitor returns using Back.
    useEffect(() => {
        const updateShadow = () => setScrolled(window.scrollY > 0);
        updateShadow();
        window.addEventListener('scroll', updateShadow, { passive: true });
        return () => window.removeEventListener('scroll', updateShadow);
    }, []);

    return (
        <header
            data-scrolled={scrolled}
            className="group/topbar pointer-events-none sticky top-0 z-40 mx-auto max-w-page px-6 pt-3"
        >
            <div className="pointer-events-auto flex min-h-16 flex-wrap items-center gap-x-2 rounded-pill bg-bg/80 px-4 py-2 backdrop-blur-xl group-data-[scrolled=true]/topbar:shadow-hover min-[390px]:flex-nowrap sm:gap-4 sm:px-6">
                <Link
                    href="/"
                    aria-label="UI Garage home"
                    className="flex items-center gap-1.5 rounded-pill text-h3 text-ink"
                >
                    {/* The mark sits left of the wordmark and scales with
                        the type, so the pair stays balanced on phones. */}
                    <AppLogoIcon className="size-[1.25em] shrink-0" />
                    UIGarage
                </Link>
                <nav
                    aria-label="Main"
                    className="flex shrink-0 items-center gap-2 max-[389px]:order-last max-[389px]:w-full max-[389px]:justify-center sm:gap-4"
                >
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
                    <Link
                        href="/sections"
                        className="rounded-pill text-label text-ink-muted hover:text-ink"
                    >
                        Sections
                    </Link>
                    {/* Spec 012. Hidden on phones, where the bar has no
                        room left; /fonts is still linked from font pages. */}
                    <Link
                        href="/fonts"
                        className="hidden rounded-pill text-label text-ink-muted hover:text-ink sm:inline"
                    >
                        Fonts
                    </Link>
                    {billingOn && !isProMember ? (
                        <Link
                            href="/pricing"
                            className="rounded-pill text-label text-ink-muted hover:text-ink"
                        >
                            Pricing
                        </Link>
                    ) : null}
                    {auth.user && mcpOn ? (
                        <Link
                            href="/mcp-setup"
                            className="hidden rounded-pill text-label text-ink-muted hover:text-ink sm:inline"
                        >
                            MCP
                        </Link>
                    ) : null}
                </nav>
                <span className="flex-1" />
                <SearchTrigger className="hidden max-w-sm min-w-0 sm:flex" />
                {billingOn && isProMember ? (
                    <Link
                        href="/settings/billing"
                        aria-label="Pro plan, billing"
                        className="shrink-0 rounded-pill bg-brand px-3 py-1 text-caption text-on-brand hover:bg-brand-hover"
                    >
                        Pro
                    </Link>
                ) : null}
                {auth.user && savesOn ? (
                    <Link
                        href="/saved"
                        className="hidden shrink-0 items-center gap-1.5 rounded-pill text-label text-ink-muted hover:text-ink sm:inline-flex"
                    >
                        <Bookmark aria-hidden="true" className="size-4" />
                        Saved
                    </Link>
                ) : null}
                {auth.user ? (
                    <Link
                        href="/account"
                        className="shrink-0 rounded-pill px-2 py-2 text-label whitespace-nowrap text-ink hover:bg-surface-muted sm:px-4"
                    >
                        Account
                    </Link>
                ) : (
                    <Link
                        href="/login"
                        className="shrink-0 rounded-pill px-2 py-2 text-label whitespace-nowrap text-ink hover:bg-surface-muted sm:px-4"
                    >
                        Log in
                    </Link>
                )}
            </div>
            <div className="pointer-events-auto mt-2 rounded-pill bg-bg/80 backdrop-blur-xl group-data-[scrolled=true]/topbar:shadow-rest sm:hidden">
                <SearchTrigger className="border-0 bg-transparent" />
            </div>
        </header>
    );
}
