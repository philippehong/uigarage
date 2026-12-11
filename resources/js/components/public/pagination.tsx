/**
 * Pagination
 *
 * Previous and Next links with "Page 2 of 5" between them, for the Pages
 * and Sites lists. Hidden when everything fits on one page.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Pagination - the nav row
 * ---------------------------------------------------------
 *
 * Used by: pages/pages/index.tsx, pages/sites/index.tsx
 */

import { Link } from '@inertiajs/react';
import type { Paginated } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Pagination
// ──────────────────────────────────────────────
// A missing side keeps an empty span, so the page count stays centered.
export default function Pagination({
    page,
}: {
    page: Omit<Paginated<unknown>, 'items' | 'total'>;
}) {
    if (page.lastPage <= 1) {
        return null;
    }

    const linkClass =
        'inline-flex h-10 items-center rounded-pill border border-line bg-surface px-4 text-label hover:bg-surface-muted';

    return (
        <nav
            aria-label="Pagination"
            className="flex items-center justify-between gap-4"
        >
            {page.prevUrl ? (
                <Link href={page.prevUrl} className={linkClass} rel="prev">
                    Previous
                </Link>
            ) : (
                <span />
            )}
            <span className="text-small text-ink-muted tabular-nums">
                Page {page.currentPage} of {page.lastPage}
            </span>
            {page.nextUrl ? (
                <Link href={page.nextUrl} className={linkClass} rel="next">
                    Next
                </Link>
            ) : (
                <span />
            )}
        </nav>
    );
}
