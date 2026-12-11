/**
 * ProLock
 *
 * Stands in for a Pro part of a page: a blurred placeholder (fixed shapes,
 * never the real values, which the server does not send) and one "Get Pro"
 * action. It links to /pricing once the pro-billing flag is on; before
 * that it says Pro is coming soon (spec 009).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types    - props
 * 2. ProLock  - placeholder bars + overlay card
 * ---------------------------------------------------------
 *
 * Used by: resources/js/pages/sites/style-guide.tsx
 */

import { Lock } from 'lucide-react';
import { useFlag } from '@/lib/feature-flags';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
type Props = {
    title: string;
    description: string;
    /** Override the link. By default /pricing when pro-billing is on. */
    pricingHref?: string | null;
};

// ──────────────────────────────────────────────
// 2. ProLock
// ──────────────────────────────────────────────
export default function ProLock({ title, description, pricingHref }: Props) {
    const billingOn = useFlag('pro-billing');
    const href = pricingHref ?? (billingOn ? '/pricing' : null);

    return (
        <div className="relative overflow-hidden rounded-lg border border-line bg-surface">
            <div aria-hidden="true" className="grid gap-3 p-6 blur-sm">
                {[80, 64, 72, 48, 56].map((width, index) => (
                    <div
                        key={index}
                        className="h-6 rounded-pill bg-surface-muted"
                        style={{ width: `${width}%` }}
                    />
                ))}
            </div>
            <div className="absolute inset-0 grid place-items-center p-4">
                <div className="grid max-w-sm justify-items-center gap-2 rounded-lg bg-surface p-5 text-center shadow-sm">
                    <Lock
                        aria-hidden="true"
                        className="size-5 text-ink-muted"
                    />
                    <p className="text-label text-ink">{title}</p>
                    <p className="text-caption text-ink-muted">{description}</p>
                    {href ? (
                        <a
                            href={href}
                            className="mt-1 inline-flex h-10 items-center rounded-pill bg-brand px-4 text-label text-on-brand hover:bg-brand-hover focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                        >
                            Get Pro
                        </a>
                    ) : (
                        <span className="mt-1 inline-flex h-10 items-center rounded-pill bg-surface-muted px-4 text-label text-ink-muted">
                            Pro is coming soon
                        </span>
                    )}
                </div>
            </div>
        </div>
    );
}
