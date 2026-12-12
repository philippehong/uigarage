/**
 * PageActions
 *
 * The action box at the top of the page view's right column (Philippe,
 * 2026-12-12). It leads with a small preview of the site's style guide
 * (real swatches and font names) to pull people into the full guide,
 * then lists what they can do with this page: copy the site's
 * DESIGN.md, download the full page as a PNG, and save it.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types                - props
 * 2. PageActions          - the box: guide card, actions, Pro line
 * 3. StyleGuideCard       - swatches, fonts, View style guide
 * 4. CopyDesignMdButton   - fetch DESIGN.md and copy it (Pro)
 * 5. DownloadPngButton    - full page PNG, clean HD for Pro
 * 6. copyText()           - clipboard first, download as the fallback
 * ---------------------------------------------------------
 *
 * Dependencies: save-popover, paywall-popover, lib/full-page-image
 * Data source: App\Support\StyleGuidePreview (style_guide prop),
 *              PageDetailPresenter (devices[].download for Pro)
 */

import { Link } from '@inertiajs/react';
import {
    ArrowRight,
    Download,
    FileText,
    LoaderCircle,
    Palette,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import PaywallPopover from '@/components/public/paywall-popover';
import SavePopover from '@/components/public/save-popover';
import { useFlag } from '@/lib/feature-flags';
import { downloadFullPage } from '@/lib/full-page-image';
import { cn } from '@/lib/utils';
import type { PageDevice, SavesState, StyleGuidePreview } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
type Props = {
    pageId: number;
    /** "Cal.com Home", for file names and screen readers. */
    pageLabel: string;
    websiteName: string;
    /** Null when the guide link is hidden (flag off or no guide). */
    styleGuide: StyleGuidePreview | null;
    /** The device on screen. Missing while images are being prepared. */
    device?: PageDevice;
    saves: SavesState | null;
    className?: string;
};

// Every action is a quiet full-width row, so the guide button stays the
// one filled button in the box.
const ROW =
    'flex h-11 w-full items-center justify-start gap-3 rounded-sm border-0 bg-transparent px-3 text-left text-body text-ink transition-colors duration-150 hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50';

// ──────────────────────────────────────────────
// 2. PageActions
// ──────────────────────────────────────────────
export default function PageActions({
    pageId,
    pageLabel,
    websiteName,
    styleGuide,
    device,
    saves,
    className,
}: Props) {
    const billingOn = useFlag('pro-billing');
    // Only Pro gets the clean download link, so it doubles as the Pro check.
    const isPro = Boolean(device?.download);

    return (
        <div
            role="group"
            aria-label="Use this page"
            className={cn(
                'grid content-start gap-3 rounded-lg border border-line bg-surface p-3 shadow-rest lg:p-4',
                className,
            )}
        >
            {styleGuide ? (
                <StyleGuideCard guide={styleGuide} websiteName={websiteName} />
            ) : null}

            <ul className="grid gap-1" aria-label="Actions">
                {styleGuide ? (
                    <li>
                        <CopyDesignMdButton
                            href={styleGuide.design_md}
                            websiteName={websiteName}
                        />
                    </li>
                ) : null}
                {device ? (
                    <li>
                        <DownloadPngButton device={device} label={pageLabel} />
                    </li>
                ) : null}
                {saves ? (
                    <li>
                        <SavePopover
                            saves={saves}
                            target={{ type: 'page', id: pageId }}
                            label={pageLabel}
                            className={cn(ROW, 'h-11 px-3')}
                        />
                    </li>
                ) : null}
            </ul>

            {/* One line on what Pro adds, only where buying it is possible. */}
            {!isPro && billingOn ? (
                <p className="rounded-md bg-brand-soft px-3.5 py-3 text-small text-on-brand-soft">
                    Pro adds DESIGN.md, saves and clean HD images.{' '}
                    <Link
                        href="/pricing"
                        className="font-semibold underline underline-offset-4"
                    >
                        See Pro
                    </Link>
                </p>
            ) : null}
        </div>
    );
}

// ──────────────────────────────────────────────
// 3. StyleGuideCard
// ──────────────────────────────────────────────
// The whole card is one link: real colours get more clicks than a
// plain "Style guide" text link.
function StyleGuideCard({
    guide,
    websiteName,
}: {
    guide: StyleGuidePreview;
    websiteName: string;
}) {
    const meta = [
        guide.color_count > 0
            ? `${guide.color_count} ${guide.color_count === 1 ? 'colour' : 'colours'}`
            : null,
        guide.font_count > 0
            ? `${guide.font_count} ${guide.font_count === 1 ? 'font' : 'fonts'}`
            : null,
    ]
        .filter(Boolean)
        .join(', ');

    return (
        <Link
            href={guide.href}
            className="group grid gap-3 rounded-md bg-surface-muted p-3.5 focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:ring-offset-2 focus-visible:outline-none"
        >
            <span className="flex items-center justify-between gap-2">
                <span className="flex min-w-0 items-center gap-2 text-label text-ink">
                    <Palette
                        aria-hidden="true"
                        strokeWidth={1.75}
                        className="size-4 shrink-0"
                    />
                    <span className="truncate">{websiteName} style guide</span>
                </span>
                {meta ? (
                    <span className="shrink-0 text-caption text-ink-muted">
                        {meta}
                    </span>
                ) : null}
            </span>

            {guide.colors.length > 0 ? (
                <span
                    className="grid grid-cols-5 gap-1.5"
                    aria-label={`Colours: ${guide.colors.join(', ')}`}
                    role="img"
                >
                    {guide.colors.map((hex) => (
                        <span
                            key={hex}
                            className="h-9 rounded-xs shadow-[inset_0_0_0_1px_rgba(128,128,128,0.25)]"
                            style={{ backgroundColor: hex }}
                        />
                    ))}
                </span>
            ) : null}

            {guide.fonts.length > 0 ? (
                <span className="flex gap-1.5">
                    {guide.fonts.map((name) => (
                        <span
                            key={name}
                            className="flex min-w-0 flex-1 items-baseline gap-1.5 rounded-xs bg-surface px-2.5 py-2 text-caption text-ink-muted"
                        >
                            <span
                                aria-hidden="true"
                                className="text-h3 leading-none text-ink"
                            >
                                Aa
                            </span>
                            <span className="truncate">{name}</span>
                        </span>
                    ))}
                </span>
            ) : null}

            <span className="flex h-11 items-center justify-center gap-2 rounded-pill bg-brand text-label text-on-brand transition-transform duration-150 group-hover:bg-brand-hover group-active:scale-[0.97]">
                View style guide
                <ArrowRight aria-hidden="true" className="size-4" />
            </span>
        </Link>
    );
}

// ──────────────────────────────────────────────
// 4. CopyDesignMdButton
// ──────────────────────────────────────────────
// Pro: fetches the same DESIGN.md the style guide page downloads and
// puts it on the clipboard. Free: the locked row opens the paywall.
function CopyDesignMdButton({
    href,
    websiteName,
}: {
    href: string | null;
    websiteName: string;
}) {
    const [busy, setBusy] = useState(false);

    if (!href) {
        return (
            <PaywallPopover
                title="DESIGN.md is a Pro feature"
                description={`Pro copies ${websiteName}'s DESIGN.md, ready to paste into your AI agent or project.`}
                triggerClassName={cn(ROW, 'gap-3')}
            >
                Copy DESIGN.md
            </PaywallPopover>
        );
    }

    const handleClick = async () => {
        setBusy(true);

        try {
            const copied = await copyText(href);
            if (copied) {
                toast.success('DESIGN.md copied. Paste it into your AI tool.');
            } else {
                toast.success(
                    'Your browser blocked the clipboard, so we downloaded DESIGN.md instead.',
                );
            }
        } catch {
            toast.error('DESIGN.md could not be copied. Try again.');
        } finally {
            setBusy(false);
        }
    };

    const Icon = busy ? LoaderCircle : FileText;

    return (
        <button
            type="button"
            onClick={handleClick}
            disabled={busy}
            className={ROW}
        >
            <Icon
                aria-hidden="true"
                strokeWidth={1.75}
                className={cn('size-4 shrink-0', busy && 'animate-spin')}
            />
            Copy DESIGN.md
        </button>
    );
}

// ──────────────────────────────────────────────
// 5. DownloadPngButton
// ──────────────────────────────────────────────
// Free: the stitched full page with the UI Garage footer. Pro: the
// clean HD original, sent by the server as a file.
function DownloadPngButton({
    device,
    label,
}: {
    device: PageDevice;
    label: string;
}) {
    const [busy, setBusy] = useState(false);

    const handleClick = async () => {
        if (device.download) {
            clickLink(device.download);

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
            aria-label={`Download the full ${device.label.toLowerCase()} page as a PNG`}
            className={ROW}
        >
            <Icon
                aria-hidden="true"
                strokeWidth={1.75}
                className={cn('size-4 shrink-0', busy && 'animate-spin')}
            />
            <span className="flex-1">Download PNG</span>
            {device.download ? (
                <span className="text-caption text-ink-muted">HD</span>
            ) : null}
        </button>
    );
}

// ──────────────────────────────────────────────
// 6. copyText()
// ──────────────────────────────────────────────
// Safari only allows a clipboard write inside the click, so the fetch is
// handed to ClipboardItem as a promise instead of awaited first. Where
// the browser refuses, the file downloads instead and we say so.
// Returns true when copied, false when it fell back to the download.
export async function copyText(href: string): Promise<boolean> {
    const text = fetch(href, { credentials: 'same-origin' }).then(
        (response) => {
            if (!response.ok) {
                throw new Error(`DESIGN.md answered ${response.status}`);
            }

            return response.text();
        },
    );

    try {
        if (
            typeof ClipboardItem !== 'undefined' &&
            navigator.clipboard?.write
        ) {
            await navigator.clipboard.write([
                new ClipboardItem({
                    'text/plain': text.then(
                        (value) => new Blob([value], { type: 'text/plain' }),
                    ),
                }),
            ]);
        } else {
            await navigator.clipboard.writeText(await text);
        }

        return true;
    } catch {
        // A failed fetch is a real error and throws here; a refused
        // clipboard is not, so the file downloads instead.
        await text;
        clickLink(href);

        return false;
    }
}

// A plain link click: the response is an attachment, so the page stays.
function clickLink(url: string) {
    const link = document.createElement('a');
    link.href = url;
    link.rel = 'noopener';
    document.body.appendChild(link);
    link.click();
    link.remove();
}
