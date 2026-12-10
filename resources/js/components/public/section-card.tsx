/**
 * SectionCard
 *
 * One gallery card: the watermarked thumbnail in a fixed-ratio well, the
 * website and the section type. The whole card is one link.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. SectionCard      - the card
 * 2. SectionCardGrid  - the responsive grid around cards
 * 3. SkeletonGrid     - loading state in the real layout
 * ---------------------------------------------------------
 *
 * Dependencies: Inertia Link
 * Data source: App\Http\Presenters\SectionCardPresenter
 */

import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { SectionCard as SectionCardData } from '@/types/public';

// ──────────────────────────────────────────────
// 1. SectionCard
// ──────────────────────────────────────────────
// `priority` is for the first card only: it loads eagerly with high
// fetch priority, every other card is lazy (DESIGN.md section 9).
export default function SectionCard({
    section,
    priority = false,
}: {
    section: SectionCardData;
    priority?: boolean;
}) {
    // A section wider than the 16:9 well (a navbar, a logo strip) is shown
    // whole and centered. Taller ones fill the well from the top.
    const isWide = section.image
        ? section.image.width / section.image.height > 16 / 9
        : false;
    const subtitle = section.industry
        ? `${section.type.name} in ${section.industry}`
        : section.type.name;

    return (
        <Link
            href={section.url}
            className="group block rounded-lg border border-line bg-surface p-3 shadow-rest transition-transform duration-150 ease-out hover:-translate-y-0.5 hover:shadow-hover"
        >
            <figure className="m-0">
                <div className="aspect-video overflow-hidden rounded-md bg-surface-sunken">
                    {section.image ? (
                        <img
                            src={section.image.src}
                            width={section.image.width}
                            height={section.image.height}
                            alt={section.alt}
                            loading={priority ? 'eager' : 'lazy'}
                            fetchPriority={priority ? 'high' : 'auto'}
                            decoding="async"
                            className={
                                isWide
                                    ? 'size-full object-contain object-center'
                                    : 'size-full object-cover object-top'
                            }
                        />
                    ) : null}
                </div>
                <figcaption className="flex items-center gap-3 px-1 pt-3">
                    <span
                        aria-hidden="true"
                        className="flex size-8 shrink-0 items-center justify-center rounded-pill bg-surface-muted text-caption text-ink-muted uppercase"
                    >
                        {section.website.name.charAt(0)}
                    </span>
                    <span className="min-w-0">
                        <span className="block truncate text-label text-ink">
                            {section.website.name}
                        </span>
                        <span className="block truncate text-small text-ink-muted">
                            {subtitle}
                        </span>
                    </span>
                </figcaption>
            </figure>
        </Link>
    );
}

// ──────────────────────────────────────────────
// 2. SectionCardGrid
// ──────────────────────────────────────────────
// 1 column under 640, 2 under 1024, 3 under 1280, 4 above (DESIGN.md).
export function SectionCardGrid({ children }: { children: ReactNode }) {
    return (
        <div className="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            {children}
        </div>
    );
}

// ──────────────────────────────────────────────
// 3. SkeletonGrid
// ──────────────────────────────────────────────
export function SkeletonGrid({ count = 8 }: { count?: number }) {
    return (
        <SectionCardGrid>
            {Array.from({ length: count }, (_, index) => (
                <div
                    key={index}
                    aria-hidden="true"
                    className="rounded-lg border border-line bg-surface p-3"
                >
                    <div className="aspect-video animate-pulse rounded-md bg-surface-sunken" />
                    <div className="flex items-center gap-3 px-1 pt-3">
                        <span className="size-8 rounded-pill bg-surface-sunken" />
                        <span className="h-4 w-1/2 rounded-pill bg-surface-sunken" />
                    </div>
                </div>
            ))}
        </SectionCardGrid>
    );
}
