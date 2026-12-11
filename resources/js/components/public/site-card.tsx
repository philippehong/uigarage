/**
 * SiteCard
 *
 * One website card on the home page: the top of its cover page in a fixed
 * 4:3 well, the website icon and name, and how many pages it has. The
 * whole card is one link to the website page.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. SiteCard - the card
 * 2. Helpers  - "1 page" / "8 pages in Fintech"
 * ---------------------------------------------------------
 *
 * Dependencies: Inertia Link, components/public/site-icon
 * Data source: App\Http\Presenters\SiteCardPresenter
 */

import { Link } from '@inertiajs/react';
import SiteIcon from '@/components/public/site-icon';
import type { SiteCard as SiteCardData } from '@/types/public';

// ──────────────────────────────────────────────
// 1. SiteCard
// ──────────────────────────────────────────────
// Same frame as PageCard, so a grid can mix both later. `priority` is for
// the first card only (DESIGN.md section 9).
export default function SiteCard({
    site,
    priority = false,
}: {
    site: SiteCardData;
    priority?: boolean;
}) {
    return (
        <Link
            href={site.url}
            className="group block rounded-lg border border-line bg-surface p-3 shadow-rest transition-transform duration-150 ease-out hover:-translate-y-0.5 hover:shadow-hover"
        >
            <figure className="m-0">
                <div className="aspect-[4/3] overflow-hidden rounded-md bg-surface-sunken">
                    {site.image ? (
                        <img
                            src={site.image.src}
                            width={site.image.width}
                            height={site.image.height}
                            alt={site.alt}
                            loading={priority ? 'eager' : 'lazy'}
                            fetchPriority={priority ? 'high' : 'auto'}
                            decoding="async"
                            className="size-full object-cover object-top"
                        />
                    ) : (
                        <span className="flex size-full items-center justify-center text-small text-ink-subtle">
                            Preview coming soon
                        </span>
                    )}
                </div>
                <figcaption className="flex items-center gap-3 px-1 pt-3">
                    <SiteIcon name={site.name} icon={site.icon} size="md" />
                    <span className="min-w-0">
                        <span className="block truncate text-label text-ink">
                            {site.name}
                        </span>
                        <span className="block truncate text-small text-ink-muted">
                            {subtitle(site)}
                        </span>
                    </span>
                </figcaption>
            </figure>
        </Link>
    );
}

// ──────────────────────────────────────────────
// 2. Helpers
// ──────────────────────────────────────────────
export function subtitle(site: SiteCardData): string {
    const pages = `${site.pageCount} ${site.pageCount === 1 ? 'page' : 'pages'}`;

    return site.industry ? `${pages} in ${site.industry}` : pages;
}
