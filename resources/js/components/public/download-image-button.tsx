/**
 * DownloadImageButton
 *
 * A round icon button that saves one section's image as a PNG, named
 * after the page and section (acme-pricing-pricing-table.png). It sits
 * next to Copy to AI on the page and in the section list.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. DownloadImageButton - busy state, toast on failure
 * ---------------------------------------------------------
 *
 * Dependencies: lib/section-copy (downloadSectionImage), sonner, lucide-react
 * Data source: PageSection.images and PageSection.copy
 */

import { Download, LoaderCircle } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { downloadSectionImage } from '@/lib/section-copy';
import { cn } from '@/lib/utils';
import type { CopyPayload } from '@/types/public';

// ──────────────────────────────────────────────
// 1. DownloadImageButton
// ──────────────────────────────────────────────
// Icon only, so it needs an aria-label (DESIGN.md). Disabled while
// working, so a double click never saves two files. The browser's own
// download bar is the success signal, so only failures get a toast.
export default function DownloadImageButton({
    imageUrl,
    payload,
    label,
    className,
}: {
    imageUrl: string;
    payload: CopyPayload;
    label: string;
    className?: string;
}) {
    const [busy, setBusy] = useState(false);

    const handleClick = async () => {
        setBusy(true);

        try {
            await downloadSectionImage(imageUrl, payload);
        } catch {
            toast.error('The image could not be downloaded. Try again.');
        } finally {
            setBusy(false);
        }
    };

    const Icon = busy ? LoaderCircle : Download;

    return (
        <button
            type="button"
            onClick={handleClick}
            disabled={busy}
            aria-label={`Download ${label} image`}
            title="Download image"
            className={cn(
                'inline-flex size-9 shrink-0 items-center justify-center rounded-pill border border-line bg-surface text-ink transition-transform duration-150 hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.97] disabled:cursor-not-allowed disabled:opacity-50',
                className,
            )}
        >
            <Icon
                aria-hidden="true"
                strokeWidth={1.75}
                className={cn('size-4', busy && 'animate-spin')}
            />
        </button>
    );
}
