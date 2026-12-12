/**
 * CopyPromptButton
 *
 * The "Copy prompt" pill of one section (renamed from "Copy to AI",
 * Philippe 2026-12-12). One click copies a ready-to-paste prompt (the
 * request, the words, style values and layout). The toast then says where
 * to paste it and offers "Copy image" for the clean HD screenshot, as a
 * second clipboard write: chat apps drop one half of a mixed paste.
 * Pro only: without a clean image URL (free viewers get none) it shows
 * the Pro paywall instead.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Messages          - toast text per result
 * 2. CopyPromptButton  - the button with its busy state, or the paywall
 * 3. copyImageStep()   - the toast's "Copy image" action
 * ---------------------------------------------------------
 *
 * Dependencies: lib/section-prompt, lib/section-copy,
 *               components/public/paywall-popover, sonner, lucide-react
 * Data source: PageSection.downloads (clean image, Pro only),
 *              PageSection.images (public screenshot link) and PageSection.copy
 */

import { Check, LoaderCircle, Sparkles } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import PaywallPopover from '@/components/public/paywall-popover';
import { copyPromptText, copySectionImage } from '@/lib/section-copy';
import type { CopyResult } from '@/lib/section-copy';
import { buildSectionPrompt } from '@/lib/section-prompt';
import { cn } from '@/lib/utils';
import type { CopyPayload } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Messages
// ──────────────────────────────────────────────
// The first toast answers "what do I do now?", which the old JSON never did.
export const PASTE_HINT = 'Paste it into Claude, ChatGPT, Cursor or v0.';

export function promptMessage(result: CopyResult): string {
    if (result.status === 'copied') {
        return 'Prompt copied';
    }

    return result.reason === 'blocked'
        ? 'Your browser blocked the clipboard, so we downloaded the prompt instead.'
        : 'Your browser cannot copy here, so we downloaded the prompt instead.';
}

export function imageMessage(result: CopyResult): string {
    if (result.status === 'copied') {
        return 'Image copied. Paste it in the same chat.';
    }

    return result.reason === 'blocked'
        ? 'Your browser blocked the clipboard, so we downloaded the image instead.'
        : 'Your browser cannot copy images, so we downloaded the image instead.';
}

// ──────────────────────────────────────────────
// 2. CopyPromptButton
// ──────────────────────────────────────────────
// Disabled while working, so a double click never copies twice. The
// check mark stays for 2 seconds as a second, quieter confirmation.
export default function CopyPromptButton({
    imageUrl,
    screenshotUrl = null,
    payload,
    label,
    className,
    compact = false,
}: {
    // The clean HD image (PageSection.downloads). Null for free viewers.
    imageUrl: string | null;
    // The public image, linked in the prompt for AI tools that open links.
    screenshotUrl?: string | null;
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
                title="Copy prompt is a Pro feature"
                description="Copy a ready-to-paste prompt with this section's words, layout, colours and fonts, plus the clean HD image. Paste it into Claude, ChatGPT, Cursor or v0 to rebuild it."
                triggerClassName={cn(
                    'h-9 shrink-0 justify-center rounded-pill border border-line bg-surface text-label text-ink hover:bg-surface-muted',
                    compact ? 'w-9' : 'px-3',
                    className,
                )}
            >
                {compact ? (
                    <span className="sr-only">Copy prompt for {label}</span>
                ) : (
                    'Copy prompt'
                )}
            </PaywallPopover>
        );
    }

    const handleClick = async () => {
        setState('busy');

        try {
            const prompt = buildSectionPrompt(payload, screenshotUrl);
            const result = await copyPromptText(prompt, payload);
            toast.success(promptMessage(result), {
                description: `${PASTE_HINT} Then add the image.`,
                duration: 10_000,
                action: {
                    label: 'Copy image',
                    onClick: () => copyImageStep(imageUrl, payload),
                },
            });
            setState('done');
            setTimeout(() => setState('idle'), 2000);
        } catch {
            toast.error('The prompt could not be copied. Try again.');
            setState('idle');
        }
    };

    const Icon =
        state === 'busy' ? LoaderCircle : state === 'done' ? Check : Sparkles;

    return (
        <button
            type="button"
            onClick={handleClick}
            disabled={state === 'busy'}
            aria-label={`Copy prompt for ${label}`}
            title={compact ? 'Copy prompt' : undefined}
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
            {compact ? null : 'Copy prompt'}
        </button>
    );
}

// ──────────────────────────────────────────────
// 3. copyImageStep()
// ──────────────────────────────────────────────
// Runs inside the toast button's click, so the clipboard write keeps the
// user gesture (Safari needs it, see lessons-react).
export async function copyImageStep(
    imageUrl: string,
    payload: CopyPayload,
): Promise<void> {
    try {
        const result = await copySectionImage(imageUrl, payload);
        toast.success(imageMessage(result));
    } catch {
        toast.error('The image could not be copied. Try Download instead.');
    }
}
