/**
 * SectionList
 *
 * The list of a page's visible sections, top to bottom. Each row is an
 * anchor link to its outline (#slug), so jumping works before JavaScript
 * loads, plus an icon-only Copy to AI button that always fits the panel
 * (spec 004: the wide button used to push the panel sideways). Sticky beside the page on desktop, a
 * bottom sheet on phones (spec 002, US2).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. SectionRows     - the rows, shared by both layouts
 * 2. SectionList     - desktop sticky panel
 * 3. SectionSheet    - phone pill that opens a bottom sheet
 * ---------------------------------------------------------
 *
 * Dependencies: ui/sheet, components/public/copy-to-ai-button
 * Data source: PageDetail.sections
 */

import { ListTree } from 'lucide-react';
import { useState } from 'react';
import CopyToAiButton from '@/components/public/copy-to-ai-button';
import DownloadImageButton from '@/components/public/download-image-button';
import {
    Sheet,
    SheetContent,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { cn } from '@/lib/utils';
import type { DeviceKey, PageSection } from '@/types/public';

type Props = {
    sections: PageSection[];
    device: DeviceKey;
    activeSlug: string | null;
    onPick?: () => void;
};

// ──────────────────────────────────────────────
// 1. SectionRows
// ──────────────────────────────────────────────
export function SectionRows({ sections, device, activeSlug, onPick }: Props) {
    return (
        // A minmax(0,1fr) column keeps each row as wide as the
        // panel. A plain grid row grows to its longest text and pushes the
        // Copy button out of view.
        <ol className="grid grid-cols-[minmax(0,1fr)] gap-1">
            {sections.map((section) => {
                const image = section.images[device];
                const payload = section.copy[device];
                const name = section.title ?? section.type.name;

                return (
                    <li
                        key={section.slug}
                        className={cn(
                            'flex min-w-0 items-center gap-2 rounded-md p-2',
                            activeSlug === section.slug && 'bg-brand-soft',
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
                            {section.title ? (
                                <span className="block truncate text-small text-ink-muted">
                                    {section.title}
                                </span>
                            ) : null}
                        </a>
                        {image && payload ? (
                            <>
                                <DownloadImageButton
                                    imageUrl={image.src}
                                    payload={payload}
                                    label={name}
                                />
                                <CopyToAiButton
                                    imageUrl={image.src}
                                    payload={payload}
                                    label={name}
                                    compact
                                />
                            </>
                        ) : null}
                    </li>
                );
            })}
        </ol>
    );
}

// ──────────────────────────────────────────────
// 2. SectionList
// ──────────────────────────────────────────────
export default function SectionList(props: Props) {
    return (
        <nav
            aria-label="Sections on this page"
            className="sticky top-24 hidden max-h-[calc(100vh-7rem)] overflow-x-hidden overflow-y-auto rounded-lg border border-line bg-surface p-3 lg:block"
        >
            <h2 className="px-2 pb-2 text-label text-ink-muted">
                {props.sections.length}{' '}
                {props.sections.length === 1 ? 'section' : 'sections'}
            </h2>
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
                <SheetTitle className="text-h3">
                    Sections on this page
                </SheetTitle>
                <SectionRows {...props} onPick={() => setOpen(false)} />
            </SheetContent>
        </Sheet>
    );
}
