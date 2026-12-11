/**
 * LockedNote
 *
 * The note on /saved and /saved/{collection} once Pro has ended (spec
 * 009, US3): the collections are kept, with a way back to Pro.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. LockedNote - lock, two lines, Get Pro (when billing is on)
 * ---------------------------------------------------------
 *
 * Used by: pages/saved/index.tsx, pages/saved/show.tsx
 */

import { Link } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { useFlag } from '@/lib/feature-flags';

// ──────────────────────────────────────────────
// 1. LockedNote
// ──────────────────────────────────────────────
export default function LockedNote() {
    const billingOn = useFlag('pro-billing');

    return (
        <div className="flex flex-wrap items-center gap-4 rounded-lg border border-line bg-surface p-5">
            <span className="grid size-10 shrink-0 place-items-center rounded-pill bg-brand-soft text-on-brand-soft">
                <Lock aria-hidden="true" className="size-4" />
            </span>
            <div className="grid min-w-0 flex-1 gap-1">
                <p className="text-label text-ink">Your collections are kept</p>
                <p className="text-small text-ink-muted">
                    Saves are a Pro feature. Get Pro again to open and add to
                    them.
                </p>
            </div>
            {billingOn ? (
                <Link
                    href="/pricing"
                    className="inline-flex h-10 items-center rounded-pill bg-brand px-4 text-label text-on-brand hover:bg-brand-hover focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                >
                    Get Pro
                </Link>
            ) : null}
        </div>
    );
}
