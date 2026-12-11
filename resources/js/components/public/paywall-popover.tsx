/**
 * PaywallPopover
 *
 * A locked Pro control (spec 009, FR-011). It looks like the real button
 * with a lock; pressing it explains what Pro adds, in a popover on larger
 * screens and a bottom sheet on phones. "Get Pro" goes to /pricing once
 * the pro-billing flag is on; before that it says Pro is coming soon.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types           - props
 * 2. PaywallPopover  - trigger + popover or sheet
 * 3. PaywallBody     - lock, title, text, one action
 * ---------------------------------------------------------
 *
 * Used by: style-guide/parts.tsx (downloads), section-style-card.tsx (copy)
 */

import { Lock } from 'lucide-react';
import type { ReactNode } from 'react';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useIsMobile } from '@/hooks/use-mobile';
import { useFlag } from '@/lib/feature-flags';
import { cn } from '@/lib/utils';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
type Props = {
    /** Heading in the popover, e.g. "Downloads are a Pro feature". */
    title: string;
    description: string;
    /** What the locked button shows; a lock icon is added in front. */
    children: ReactNode;
    triggerClassName?: string;
};

// ──────────────────────────────────────────────
// 2. PaywallPopover
// ──────────────────────────────────────────────
export default function PaywallPopover({
    title,
    description,
    children,
    triggerClassName,
}: Props) {
    const isMobile = useIsMobile();
    const trigger = (
        <button
            type="button"
            className={cn(
                'inline-flex items-center gap-2 focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none',
                triggerClassName,
            )}
        >
            <Lock aria-hidden="true" className="size-3.5 shrink-0" />
            {children}
            <span className="sr-only">(Pro)</span>
        </button>
    );

    if (isMobile) {
        return (
            <Sheet>
                <SheetTrigger asChild>{trigger}</SheetTrigger>
                <SheetContent
                    side="bottom"
                    className="rounded-t-[24px] border-line bg-surface p-6"
                >
                    <SheetTitle className="sr-only">{title}</SheetTitle>
                    <SheetDescription className="sr-only">
                        {description}
                    </SheetDescription>
                    <PaywallBody title={title} description={description} />
                </SheetContent>
            </Sheet>
        );
    }

    return (
        <Popover>
            <PopoverTrigger asChild>{trigger}</PopoverTrigger>
            <PopoverContent>
                <PaywallBody title={title} description={description} />
            </PopoverContent>
        </Popover>
    );
}

// ──────────────────────────────────────────────
// 3. PaywallBody
// ──────────────────────────────────────────────
function PaywallBody({
    title,
    description,
}: {
    title: string;
    description: string;
}) {
    const billingOn = useFlag('pro-billing');

    return (
        <div className="grid gap-3">
            <span className="grid size-9 place-items-center rounded-pill bg-brand-soft text-on-brand-soft">
                <Lock aria-hidden="true" className="size-4" />
            </span>
            <p className="text-label text-ink">{title}</p>
            <p className="text-small text-ink-muted">{description}</p>
            {billingOn ? (
                <a
                    href="/pricing"
                    className="inline-flex h-10 items-center justify-center rounded-pill bg-brand px-4 text-label text-on-brand hover:bg-brand-hover focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                >
                    Get Pro
                </a>
            ) : (
                <span className="inline-flex h-10 items-center justify-center rounded-pill bg-surface-muted px-4 text-label text-ink-muted">
                    Pro is coming soon
                </span>
            )}
        </div>
    );
}
