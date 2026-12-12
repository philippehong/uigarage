/**
 * FontChip
 *
 * One font as a pill link (spec 012): its name and how many websites in
 * the library use it. Used on /fonts, /fonts/category/{category} and the
 * "Similar fonts" row of a font page.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types    - FontChipData
 * 2. FontChip - the pill
 * ---------------------------------------------------------
 *
 * Data source: FontIndexController::present(), FontController (similar)
 */

import { Link } from '@inertiajs/react';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
export type FontChipData = {
    name: string;
    slug: string;
    href: string;
    sites: number;
    subcategory: string | null;
    sourceKey: string;
};

// ──────────────────────────────────────────────
// 2. FontChip
// ──────────────────────────────────────────────
// The count is read out as "12 sites" for screen readers, so the link
// name is "Inter, 12 sites" instead of "Inter 12".
export default function FontChip({ font }: { font: FontChipData }) {
    return (
        <Link
            href={font.href}
            className="inline-flex h-10 items-center gap-2 rounded-pill border border-line bg-surface px-4 text-label text-ink transition-transform duration-150 hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.97]"
        >
            {font.name}
            <span className="text-caption text-ink-muted">
                <span aria-hidden="true">{font.sites}</span>
                <span className="sr-only">
                    , {font.sites === 1 ? '1 site' : `${font.sites} sites`}
                </span>
            </span>
        </Link>
    );
}
