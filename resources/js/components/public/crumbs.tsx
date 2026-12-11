/**
 * Crumbs
 *
 * Breadcrumbs for public pages. The last crumb is the current page and
 * is not a link.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Crumbs - the breadcrumb nav
 * ---------------------------------------------------------
 *
 * Data source: seo.breadcrumbs from the public controllers
 */

import { Link } from '@inertiajs/react';
import { Fragment } from 'react';
import type { Crumb } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Crumbs
// ──────────────────────────────────────────────
export default function Crumbs({ items }: { items: Crumb[] }) {
    return (
        <nav aria-label="Breadcrumb" className="text-small text-ink-muted">
            <ol className="flex flex-wrap items-center gap-2">
                {items.map((crumb, index) => (
                    <Fragment key={`${crumb.label}-${index}`}>
                        {index > 0 ? (
                            <li aria-hidden="true" className="text-ink-subtle">
                                /
                            </li>
                        ) : null}
                        <li>
                            {crumb.href ? (
                                <Link
                                    href={crumb.href}
                                    className="rounded-xs hover:text-ink hover:underline"
                                >
                                    {crumb.label}
                                </Link>
                            ) : (
                                <span aria-current="page" className="text-ink">
                                    {crumb.label}
                                </span>
                            )}
                        </li>
                    </Fragment>
                ))}
            </ol>
        </nav>
    );
}
