/**
 * FullPageDownloadButton
 *
 * "Full page" button at the top of the section list: saves the whole
 * page on the current device as one PNG, stitched from its tiles. Pro
 * gets the clean HD original instead (spec 009, US5): the server sends
 * it as a file, so the browser saves it without leaving the page.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. FullPageDownloadButton - the button, busy state and error toast
 * 2. saveFromServer()        - follow the Pro download link
 * ---------------------------------------------------------
 *
 * Dependencies: lib/full-page-image, sonner, lucide-react
 * Used by: components/public/section-list.tsx
 */

import { Download, LoaderCircle } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { downloadFullPage } from '@/lib/full-page-image';
import { cn } from '@/lib/utils';
import type { PageDevice } from '@/types/public';

// ──────────────────────────────────────────────
// 1. FullPageDownloadButton
// ──────────────────────────────────────────────
// A quiet outlined pill: the page keeps one filled primary action.
// Disabled while stitching, which can take a second on long pages.
export default function FullPageDownloadButton({
    device,
    label,
}: {
    device: PageDevice;
    label: string;
}) {
    const [busy, setBusy] = useState(false);

    const handleClick = async () => {
        if (device.download) {
            saveFromServer(device.download);

            return;
        }

        setBusy(true);

        try {
            await downloadFullPage(device, label);
        } catch {
            toast.error('The full page could not be downloaded. Try again.');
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
            aria-label={`Download the full ${device.label.toLowerCase()} page`}
            title="Download the full page as one image"
            className="inline-flex h-8 shrink-0 items-center gap-2 rounded-pill border border-line bg-surface px-3 text-label text-ink transition-transform duration-150 hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.97] disabled:cursor-not-allowed disabled:opacity-50"
        >
            <Icon
                aria-hidden="true"
                strokeWidth={1.75}
                className={cn('size-4', busy && 'animate-spin')}
            />
            Full page
        </button>
    );
}

// ──────────────────────────────────────────────
// 2. saveFromServer()
// ──────────────────────────────────────────────
// A plain link click: the response is an attachment, so the page stays
// put and the browser's download bar shows progress for a big file.
function saveFromServer(url: string) {
    const link = document.createElement('a');
    link.href = url;
    link.rel = 'noopener';
    document.body.appendChild(link);
    link.click();
    link.remove();
}
