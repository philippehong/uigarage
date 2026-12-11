/**
 * PageCanvas
 *
 * The full captured page for one device: clean tiles stacked top to
 * bottom, with every visible section mapped at its captured position
 * (spec 002, US2). Outlines stay hidden until the section is hovered,
 * focused, linked by #anchor or hovered in the sidebar (spec 004). Positions are percentages of the
 * page size, so it works at any width with no measuring, and the
 * wrapper's aspect ratio reserves the space before any tile loads.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. outlineStyle() - box to percentage position
 * 2. PageCanvas     - tiles and outlines
 * 3. Outline        - one section: label, Copy to AI, highlight
 * ---------------------------------------------------------
 *
 * Dependencies: components/public/copy-to-ai-button
 * Data source: PageDetail.devices and PageDetail.sections
 */

import CopyToAiButton from '@/components/public/copy-to-ai-button';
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
// 2. PageCanvas
// ──────────────────────────────────────────────
// A phone capture is shown at its own width, never stretched to the
// full column. Only the first tile loads eagerly.
export default function PageCanvas({
    device,
    sections,
    activeSlug,
    hoveredSlug = null,
    pageLabel,
}: {
    device: PageDevice;
    sections: PageSection[];
    activeSlug: string | null;
    hoveredSlug?: string | null;
    pageLabel: string;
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
                        highlighted={hoveredSlug === section.slug}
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
// border, label and Copy to AI are invisible at rest so the screenshot
// reads clean. They fade in (150 ms) on hover, keyboard focus, when the
// URL anchor points here, or when the same row is hovered in the list.
function Outline({
    section,
    device,
    box,
    active,
    highlighted,
}: {
    section: PageSection;
    device: PageDevice;
    box: Box;
    active: boolean;
    highlighted: boolean;
}) {
    const shown = active || highlighted;

    const image = section.images[device.device];
    const payload = section.copy[device.device];
    const name = section.title ?? section.type.name;

    return (
        <div
            id={section.slug}
            data-active={active || undefined}
            data-highlighted={highlighted || undefined}
            aria-label={`${section.type.name} section`}
            role="region"
            className={cn(
                'group absolute scroll-mt-24 border-2 transition-[border-color,background-color] duration-150 ease-out motion-reduce:transition-none',
                shown
                    ? 'border-brand bg-brand/10'
                    : 'border-transparent focus-within:border-brand hover:border-brand',
            )}
            style={outlineStyle(box, device)}
        >
            <span
                className={cn(
                    'absolute top-2 left-2 max-w-[calc(100%-1rem)] truncate rounded-pill bg-inverse px-3 py-1 text-caption text-on-inverse transition-opacity duration-150 ease-out motion-reduce:transition-none',
                    shown
                        ? 'opacity-100'
                        : 'opacity-0 group-focus-within:opacity-100 group-hover:opacity-100',
                )}
            >
                {section.position}. {section.type.name}
            </span>
            {image && payload ? (
                <CopyToAiButton
                    imageUrl={image.src}
                    payload={payload}
                    label={name}
                    className={cn(
                        'absolute top-2 right-2 transition-opacity duration-150 ease-out motion-reduce:transition-none',
                        shown
                            ? 'opacity-100'
                            : 'opacity-0 group-focus-within:opacity-100 group-hover:opacity-100',
                    )}
                />
            ) : null}
        </div>
    );
}
