/**
 * SectionList
 *
 * The list of a page's visible sections, top to bottom. Each row is an
 * anchor link to its outline (#slug), so jumping works before JavaScript
 * loads, plus an icon-only Copy prompt button that always fits the panel
 * (spec 004: the wide button used to push the panel sideways). Pro
 * members also get a Save icon per row (spec 009 US3). Rows
 * highlight on hover. The panel header has a "Full page" download.
 * Sticky beside the page on desktop, a bottom sheet on phones (spec 002).
 * Arriving from a filtered list, matching rows say so and quote the words
 * (2026-12-12 audit), and the panel sits lower, under the match strip.

 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. SectionRows     - the rows, shared by both layouts
 *    MatchedWords    - a matching row's quote, words marked
 * 2. SectionList     - desktop sticky panel
 * 3. SectionSheet    - phone pill that opens a bottom sheet
 * ---------------------------------------------------------
 *
 * Dependencies: ui/sheet, components/public/copy-prompt-button
 * Data source: PageDetail.sections
 */

import { ListTree } from 'lucide-react';
import { useState } from 'react';
import CopyPromptButton from '@/components/public/copy-prompt-button';
import DownloadImageButton from '@/components/public/download-image-button';
import FullPageDownloadButton from '@/components/public/full-page-download-button';
import { markWords } from '@/components/public/page-card';
import SavePopover from '@/components/public/save-popover';
import SectionStyleButton from '@/components/public/section-style-card';
import {
    Sheet,
    SheetContent,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { cn } from '@/lib/utils';
import type {
    DeviceKey,
    PageDevice,
    PageSection,
    SavesState,
} from '@/types/public';

type Props = {
    sections: PageSection[];
    device: DeviceKey;
    activeSlug: string | null;
    onPick?: () => void;
    // The current device's tiles and the page label, for "Full page".
    fullPage?: { device: PageDevice; label: string };
    // Save state; the row icon shows for Pro members only. Others see the
    // locked Save on the page header, so rows stay uncluttered.
    saves?: SavesState | null;
    // Slug to quote of every section the list's filters matched.
    matched?: Record<string, string | null> | null;
    // The searched words, marked in the quotes.
    search?: string | null;
};

// ──────────────────────────────────────────────
// 1. SectionRows
// ──────────────────────────────────────────────
export function SectionRows({
    sections,
    device,
    activeSlug,
    onPick,
    saves,
    matched = null,
    search = null,
}: Props) {
    return (
        // A minmax(0,1fr) column keeps each row as wide as the
        // panel. A plain grid row grows to its longest text and pushes the
        // Copy button out of view.
        // Compact rows (28px buttons, 4px padding) so a long page's list
        // fits on screen without scrolling the panel.
        <ol className="grid grid-cols-[minmax(0,1fr)] gap-0.5">
            {sections.map((section) => {
                const image = section.images[device];
                const payload = section.copy[device];
                // Full-resolution files, free since spec 011: Download gets the
                // credited one, Copy prompt the clean one.
                const downloadUrl = section.downloads?.[device];
                const copyImageUrl =
                    section.copy_images?.[device] ?? image?.src ?? null;
                const name = section.title ?? section.type.name;

                return (
                    <li
                        key={section.slug}
                        className={cn(
                            'flex min-w-0 items-center gap-1.5 rounded-md px-2 py-1 transition-colors duration-150',
                            activeSlug === section.slug
                                ? 'bg-brand-soft'
                                : 'hover:bg-surface-muted',
                        )}
                    >
                        <a
                            href={`#${section.slug}`}
                            onClick={onPick}
                            className="min-w-0 flex-1 rounded-pill px-1 focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                        >
                            <span className="block truncate text-label text-ink">
                                {section.position}. {section.type.name}
                            </span>
                            {matched && section.slug in matched ? (
                                <span className="block truncate text-small text-on-brand-soft">
                                    {matched[section.slug] ? (
                                        <MatchedWords
                                            snippet={
                                                matched[section.slug] ?? ''
                                            }
                                            search={search}
                                        />
                                    ) : (
                                        'Matches your filters'
                                    )}
                                </span>
                            ) : section.title ? (
                                <span className="block truncate text-small text-ink-muted">
                                    {section.title}
                                </span>
                            ) : null}
                        </a>
                        {image && payload ? (
                            <>
                                <DownloadImageButton
                                    imageUrl={downloadUrl ?? image.src}
                                    payload={payload}
                                    label={name}
                                    className="h-7 w-7"
                                />
                                {section.style ? (
                                    <SectionStyleButton
                                        style={section.style}
                                        label={name}
                                        compact
                                        className="h-7 w-7"
                                    />
                                ) : null}
                                <CopyPromptButton
                                    imageUrl={copyImageUrl}
                                    screenshotUrl={image.src}
                                    payload={payload}
                                    label={name}
                                    compact
                                    className="h-7 w-7"
                                />
                            </>
                        ) : null}
                        {saves?.can_save && section.id ? (
                            <SavePopover
                                saves={saves}
                                target={{ type: 'section', id: section.id }}
                                label={name}
                                compact
                            />
                        ) : null}
                    </li>
                );
            })}
        </ol>
    );
}

// The quote on one line, the searched words marked. Plain text parts,
// so nothing from a captured site becomes markup.
function MatchedWords({
    snippet,
    search,
}: {
    snippet: string;
    search: string | null;
}) {
    return (
        <>
            <span className="sr-only">Says: </span>
            {markWords(snippet, search).map((part, index) =>
                part.marked ? (
                    <mark
                        key={index}
                        className="rounded-xs bg-brand-soft px-0.5 font-semibold text-on-brand-soft"
                    >
                        {part.text}
                    </mark>
                ) : (
                    <span key={index} className="text-ink-muted">
                        {part.text}
                    </span>
                ),
            )}
        </>
    );
}

// ──────────────────────────────────────────────
// 2. SectionList
// ──────────────────────────────────────────────
export default function SectionList(props: Props) {
    return (
        <nav
            aria-label="Sections on this page"
            className={cn(
                'sticky hidden overflow-x-hidden overflow-y-auto rounded-lg border border-line bg-surface p-3 lg:block',
                props.matched
                    ? 'top-40 max-h-[calc(100vh-11rem)]'
                    : 'top-24 max-h-[calc(100vh-7rem)]',
            )}
        >
            <div className="flex items-center justify-between gap-2 pb-1 pl-2">
                <h2 className="text-label text-ink-muted">
                    {props.sections.length}{' '}
                    {props.sections.length === 1 ? 'section' : 'sections'}
                </h2>
                {props.fullPage ? (
                    <FullPageDownloadButton {...props.fullPage} />
                ) : null}
            </div>
            <SectionRows {...props} />
        </nav>
    );
}

// ──────────────────────────────────────────────
// 3. SectionSheet
// ──────────────────────────────────────────────
// Picking a row closes the sheet, so the page can scroll to the section.
export function SectionSheet(props: Props) {
    const [open, setOpen] = useState(false);

    return (
        <Sheet open={open} onOpenChange={setOpen}>
            <SheetTrigger className="inline-flex h-10 items-center gap-2 rounded-pill border border-line bg-surface px-4 text-label text-ink lg:hidden">
                <ListTree aria-hidden="true" className="size-4" />
                Sections ({props.sections.length})
            </SheetTrigger>
            <SheetContent
                side="bottom"
                className="max-h-[80vh] overflow-y-auto rounded-t-xl border-line bg-surface p-4 text-ink"
            >
                <div className="flex items-center justify-between gap-2">
                    <SheetTitle className="text-h3">
                        Sections on this page
                    </SheetTitle>
                    {props.fullPage ? (
                        <FullPageDownloadButton {...props.fullPage} />
                    ) : null}
                </div>
                <SectionRows {...props} onPick={() => setOpen(false)} />
            </SheetContent>
        </Sheet>
    );
}
