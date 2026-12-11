/**
 * AccountLayout
 *
 * The Account section (approved Pro mockup "Account: billing"): an
 * "Account" heading, a menu on the left (a scrolling pill row on phones)
 * and the page's cards on the right. Sits inside PublicLayout, so the
 * account looks like the rest of the site.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Menu items     - Profile, Security, Appearance, then flagged ones
 * 2. AccountLayout  - heading, menu, content column
 * 3. AccountCard    - the white card every account page is built from
 * ---------------------------------------------------------
 *
 * Used by: resources/js/app.tsx for every settings/* page
 */

import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    CreditCard,
    Folder,
    Lock,
    Plug,
    SunMoon,
    UserRound,
} from 'lucide-react';
import type { PropsWithChildren, ReactNode } from 'react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useFlag } from '@/lib/feature-flags';
import { cn } from '@/lib/utils';

// ──────────────────────────────────────────────
// 1. Menu items
// ──────────────────────────────────────────────
// MCP connections and Saved open their own pages, as in the mockup.
// Flagged items only show when their feature is on for this person.
type MenuItem = { title: string; href: string; icon: LucideIcon };

function useMenuItems(): MenuItem[] {
    const billingOn = useFlag('pro-billing');
    const mcpOn = useFlag('mcp');
    const savesOn = useFlag('saves');

    return [
        { title: 'Profile', href: '/settings/profile', icon: UserRound },
        { title: 'Security', href: '/settings/security', icon: Lock },
        { title: 'Appearance', href: '/settings/appearance', icon: SunMoon },
        ...(billingOn
            ? [
                  {
                      title: 'Billing',
                      href: '/settings/billing',
                      icon: CreditCard,
                  },
              ]
            : []),
        ...(mcpOn
            ? [{ title: 'MCP connections', href: '/mcp-setup', icon: Plug }]
            : []),
        ...(savesOn ? [{ title: 'Saved', href: '/saved', icon: Folder }] : []),
    ];
}

// ──────────────────────────────────────────────
// 2. AccountLayout
// ──────────────────────────────────────────────
export default function AccountLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const items = useMenuItems();

    return (
        <div className="grid gap-8">
            <h1 className="text-h1 text-ink">Account</h1>
            <div className="grid gap-6 lg:grid-cols-[220px_minmax(0,1fr)] lg:gap-10">
                <nav
                    aria-label="Account"
                    className="-mx-6 flex gap-1 overflow-x-auto px-6 lg:mx-0 lg:grid lg:content-start lg:overflow-visible lg:px-0"
                >
                    {items.map((item) => {
                        const current = isCurrentOrParentUrl(item.href);

                        return (
                            <Link
                                key={item.href}
                                href={item.href}
                                aria-current={current ? 'page' : undefined}
                                className={cn(
                                    'flex h-10 shrink-0 items-center gap-2 rounded-pill px-4 text-label whitespace-nowrap focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none',
                                    current
                                        ? 'bg-surface-muted text-ink'
                                        : 'text-ink-muted hover:text-ink',
                                )}
                            >
                                <item.icon
                                    aria-hidden="true"
                                    strokeWidth={1.75}
                                    className="size-4"
                                />
                                {item.title}
                            </Link>
                        );
                    })}
                </nav>
                <div className="grid max-w-3xl content-start gap-6">
                    {children}
                </div>
            </div>
        </div>
    );
}

// ──────────────────────────────────────────────
// 3. AccountCard
// ──────────────────────────────────────────────
// Title on the left, an optional action or badge on the right, body
// below. Without a title it is a plain card for components that bring
// their own heading (two-factor, passkeys).
export function AccountCard({
    title,
    description,
    aside,
    className,
    children,
}: {
    title?: string;
    description?: ReactNode;
    aside?: ReactNode;
    className?: string;
    children?: ReactNode;
}) {
    return (
        <section
            className={cn(
                'grid gap-5 rounded-lg border border-line bg-surface p-6',
                className,
            )}
        >
            {title ? (
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="grid min-w-0 gap-1">
                        <h2 className="text-h3 text-ink">{title}</h2>
                        {description ? (
                            <p className="text-body text-ink-muted">
                                {description}
                            </p>
                        ) : null}
                    </div>
                    {aside}
                </div>
            ) : null}
            {children}
        </section>
    );
}
