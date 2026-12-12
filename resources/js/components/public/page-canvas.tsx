/**
 * PageCanvas
 *
 * The full captured page for one device: unmarked tiles stacked top
 * to bottom, with every visible section outlined and labeled at its
 * captured position (spec 002, US2). Positions are percentages of the
 * page size, so it works at any width with no measuring, and the
 * wrapper's aspect ratio reserves the space before any tile loads.
 * Arriving from a filtered list, the sections that matched keep their
 * outline and label on screen, with the quote of a word search, and the
 * current one is drawn in ink (2026-12-12 audit).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. outlineStyle() - box to percentage position
 * 1b. outlineCorners() - round the corners that meet the frame's corners
 * 2. PageCanvas     - tiles and outlines
 * 3. Outline        - one section: label, Download, Style, Copy prompt,
 *                     highlight, match mark and quote
 * ---------------------------------------------------------
 *
 * Dependencies: components/public/copy-prompt-button, section-style-card
 * Data source: PageDetail.devices and PageDetail.sections
 */

import CopyPromptButton from '@/components/public/copy-prompt-button';
import SectionStyleButton from '@/components/public/section-style-card';
import DownloadImageButton from '@/components/public/download-image-button';
import { MatchQuote } from '@/components/public/page-card';
import { cn } from '@/lib/utils';
import type { Box, PageDevice, PageSection } from '@/types/public';

// ──────────────────────────────────────────────
// 1. outlineStyle()
// ──────────────────────────────────────────────
export function outlineStyle(
    box: Box,
    page: { width: number; height: number },
): { left: string; top: string; width: string; height: string } {
    const percent = (value: number, total: number) =>
        `${((value / Math.max(1, total)) * 100).toFixed(4)}%`;

    return {
        left: percent(box.x, page.width),
        top: percent(box.y, page.height),
        width: percent(box.width, page.width),
        height: percent(box.height, page.height),
    };
}

// ──────────────────────────────────────────────
// 1b. outlineCorners()
// ──────────────────────────────────────────────
// The frame is a rounded-lg card that clips its content. A square
// outline in a rounded corner gets its corner cut off, so each corner of
// the outline that sits on a corner of the frame takes the same radius.
// Boxes are in CSS px; 2 px of slack absorbs rounding in the capture.
const EDGE_SLACK = 2;

export function outlineCorners(
    box: Box,
    page: { width: number; height: number },
): string {
    const top = box.y <= EDGE_SLACK;
    const bottom = box.y + box.height >= page.height - EDGE_SLACK;
    const left = box.x <= EDGE_SLACK;
    const right = box.x + box.width >= page.width - EDGE_SLACK;

    return cn(
        top && left && 'rounded-tl-lg',
        top && right && 'rounded-tr-lg',
        bottom && left && 'rounded-bl-lg',
        bottom && right && 'rounded-br-lg',
    );
}

// ──────────────────────────────────────────────
// 2. PageCanvas
// ──────────────────────────────────────────────
// A phone capture is shown at its own width, never stretched to the
// full column. Only the first tile loads eagerly.
export default function PageCanvas({
    device,
    sections,
    activeSlug,
    pageLabel,
    matched = null,
    currentSlug = null,
    search = null,
}: {
    device: PageDevice;
    sections: PageSection[];
    activeSlug: string | null;
    pageLabel: string;
    // Slug to quote (null for a non-word filter) of every matching section.
    matched?: Record<string, string | null> | null;
    // The match the strip is on.
    currentSlug?: string | null;
    // The searched words, marked in the quotes.
    search?: string | null;
}) {
    return (
        <div
            className="relative mx-auto w-full overflow-hidden rounded-lg border border-line bg-surface-sunken"
            style={{
                maxWidth: `${device.width}px`,
                aspectRatio: `${device.width} / ${device.height}`,
            }}
        >
            {device.tiles.map((tile, index) => (
                <img
                    key={tile.src}
                    src={tile.src}
                    alt={index === 0 ? `${pageLabel}, ${device.label}` : ''}
                    width={device.width}
                    height={tile.height}
                    loading={index === 0 ? 'eager' : 'lazy'}
                    fetchPriority={index === 0 ? 'high' : 'auto'}
                    decoding="async"
                    className="absolute left-0 w-full"
                    style={{
                        top: `${(tile.top / device.height) * 100}%`,
                        height: `${(tile.height / device.height) * 100}%`,
                    }}
                />
            ))}
            {sections.map((section) => {
                const box = section.boxes[device.device];

                return box ? (
                    <Outline
                        key={section.slug}
                        section={section}
                        device={device}
                        box={box}
                        active={activeSlug === section.slug}
                        match={
                            matched && section.slug in matched
                                ? {
                                      snippet: matched[section.slug],
                                      current: currentSlug === section.slug,
                                  }
                                : null
                        }
                        search={search}
                        stripAbove={matched !== null}
                    />
                ) : null;
            })}
        </div>
    );
}

// ──────────────────────────────────────────────
// 3. Outline
// ──────────────────────────────────────────────
// The id is the section slug, so /sites/acme/home#hero lands here. The
// design shows clean: the border, label and Copy prompt fade in only on
// hover or keyboard focus, or while the section is the #anchor target
// (spec 004). Only opacity animates (DESIGN.md Motion), 150ms ease-out.
// A matching section shows its outline and label all the time, not only
// on hover: the person came here to find it. `stripAbove` makes room for
// the sticky match strip when jumping to an anchor.
function Outline({
    section,
    device,
    box,
    active,
    match = null,
    search = null,
    stripAbove = false,
}: {
    section: PageSection;
    device: PageDevice;
    box: Box;
    active: boolean;
    match?: { snippet: string | null; current: boolean } | null;
    search?: string | null;
    stripAbove?: boolean;
}) {
    const image = section.images[device.device];
    const payload = section.copy[device.device];
    // Full-resolution files, free since spec 011: Download gets the
    // credited one, Copy prompt the clean one.
    const downloadUrl = section.downloads?.[device.device];
    const copyImageUrl =
        section.copy_images?.[device.device] ?? image?.src ?? null;
    const name = section.title ?? section.type.name;
    const corners = outlineCorners(box, device);
    const reveal = cn(
        'opacity-0 transition-opacity duration-150 ease-out group-focus-within:opacity-100 group-hover:opacity-100',
        (active || match) && 'opacity-100',
    );

    return (
        <div
            id={section.slug}
            data-active={active || undefined}
            data-match={match ? (match.current ? 'current' : 'yes') : undefined}
            aria-label={`${section.type.name} section`}
            role="region"
            className={cn(
                'group absolute',
                stripAbove ? 'scroll-mt-40' : 'scroll-mt-24',
            )}
            style={outlineStyle(box, device)}
        >
            <div
                aria-hidden="true"
                className={cn(
                    'pointer-events-none absolute inset-0 border-2 border-brand',
                    corners,
                    active && 'bg-brand/10',
                    match && 'border-[3px]',
                    match?.current && 'border-ink',
                    reveal,
                )}
            />
            {match?.snippet ? (
                <div className="pointer-events-none absolute bottom-3 left-3 max-w-[min(28rem,calc(100%-1.5rem))] rounded-md bg-surface px-2 pb-2 shadow-hover">
                    <MatchQuote snippet={match.snippet} search={search} />
                </div>
            ) : null}
            <span
                className={cn(
                    'absolute top-3 left-3 max-w-[calc(100%-1.5rem)] truncate rounded-pill bg-inverse px-3 py-1 text-caption text-on-inverse',
                    reveal,
                )}
            >
                {section.position}. {section.type.name}
            </span>
            {image && payload ? (
                <div
                    className={cn(
                        'absolute top-3 right-3 flex items-center gap-2',
                        reveal,
                    )}
                >
                    <DownloadImageButton
                        imageUrl={downloadUrl ?? image.src}
                        payload={payload}
                        label={name}
                    />
                    {section.style ? (
                        <SectionStyleButton
                            style={section.style}
                            label={name}
                        />
                    ) : null}
                    <CopyPromptButton
                        imageUrl={copyImageUrl}
                        screenshotUrl={image.src}
                        payload={payload}
                        label={name}
                    />
                </div>
            ) : null}
        </div>
    );
}
