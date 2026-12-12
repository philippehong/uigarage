/**
 * CopyToAiButton
 *
 * The "Copy to AI" pill of one section. One click copies the clean HD
 * section image and its JSON, or downloads both when the browser cannot
 * copy images, and a toast says which happened (spec 002, US3).
 * Copy to AI is Pro only (Philippe, 2026-12-12): without a clean image
 * URL (free viewers get none) it shows the Pro paywall instead.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Messages        - toast text per result
 * 2. CopyToAiButton  - the button with its busy state, or the paywall
 * ---------------------------------------------------------
 *
 * Dependencies: lib/copy-to-ai, components/public/paywall-popover, sonner, lucide-react
 * Data source: PageSection.downloads (clean image, Pro only) and PageSection.copy
 */

import { Check, Copy, LoaderCircle } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import PaywallPopover from '@/components/public/paywall-popover';
import { copySectionToAi } from '@/lib/copy-to-ai';
import type { CopyResult } from '@/lib/copy-to-ai';
import { cn } from '@/lib/utils';
import type { CopyPayload } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Messages
// ──────────────────────────────────────────────
export function resultMessage(result: CopyResult): string {
    if (result.status === 'copied') {
        return 'Copied image and details';
    }

    return result.reason === 'blocked'
        ? 'Your browser blocked the clipboard, so we downloaded the image and details instead.'
        : 'Your browser cannot copy images, so we downloaded the image and details instead.';
}

// ──────────────────────────────────────────────
// 2. CopyToAiButton
// ──────────────────────────────────────────────
// Disabled while working, so a double click never copies twice. The
// check mark stays for 2 seconds as a second, quieter confirmation.
export default function CopyToAiButton({
    imageUrl,
    payload,
    label,
    className,
    compact = false,
}: {
    // The clean HD image (PageSection.downloads). Null for free viewers.
    imageUrl: string | null;
    payload: CopyPayload;
    label: string;
    className?: string;
    // Icon only (a 36 px circle), for narrow places like the section list.
    compact?: boolean;
}) {
    const [state, setState] = useState<'idle' | 'busy' | 'done'>('idle');

    if (!imageUrl) {
        return (
            <PaywallPopover
                title="Copy to AI is a Pro feature"
                description="Copy the clean HD image with its layout, colours and text, ready to paste into Claude, ChatGPT or Cursor."
                triggerClassName={cn(
                    'h-9 shrink-0 justify-center rounded-pill border border-line bg-surface text-label text-ink hover:bg-surface-muted',
                    compact ? 'w-9' : 'px-3',
                    className,
                )}
            >
                {compact ? (
                    <span className="sr-only">Copy {label} to AI</span>
                ) : (
                    'Copy to AI'
                )}
            </PaywallPopover>
        );
    }

    const handleClick = async () => {
        setState('busy');

        try {
            const result = await copySectionToAi(imageUrl, payload);
            toast.success(resultMessage(result));
            setState('done');
            setTimeout(() => setState('idle'), 2000);
        } catch {
            toast.error('The section could not be copied. Try again.');
            setState('idle');
        }
    };

    const Icon =
        state === 'busy' ? LoaderCircle : state === 'done' ? Check : Copy;

    return (
        <button
            type="button"
            onClick={handleClick}
            disabled={state === 'busy'}
            aria-label={`Copy ${label} to AI`}
            title={compact ? 'Copy to AI' : undefined}
            className={cn(
                'inline-flex h-9 shrink-0 items-center justify-center gap-2 rounded-pill border border-line bg-surface text-label',
                compact ? 'w-9' : 'px-3',
                'text-ink transition-transform duration-150 hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.97] disabled:cursor-not-allowed disabled:opacity-50',
                className,
            )}
        >
            <Icon
                aria-hidden="true"
                className={cn('size-4', state === 'busy' && 'animate-spin')}
            />
            {compact ? null : 'Copy to AI'}
        </button>
    );
}
