/**
 * SiteCard
 *
 * One website on the home page's "Newest sites" (spec 004): the cover of
 * its first page in a 4:3 well, then its icon, name, industry and how
 * many pages it has. The whole card links to the website page. Same
 * frame as PageCard, so both grids look alike.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. SiteCard - cover, icon, name, subtitle
 * 2. subtitle() - "Payments, 8 pages"
 * ---------------------------------------------------------
 *
 * Dependencies: Inertia Link, SiteIcon
 * Data source: App\Http\Presenters\WebsiteCardPresenter
 */

import { Link } from '@inertiajs/react';
import SiteIcon from '@/components/public/site-icon';
import type { SiteCard as SiteCardData } from '@/types/public';

// ──────────────────────────────────────────────
// 1. SiteCard
// ──────────────────────────────────────────────
// `priority` is for the first card only, as with PageCard.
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
                            alt={`${site.name} website`}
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
                    <SiteIcon name={site.name} icon={site.icon} />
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
// 2. subtitle()
// ──────────────────────────────────────────────
export function subtitle(site: SiteCardData): string {
    const pages = `${site.pages} ${site.pages === 1 ? 'page' : 'pages'}`;

    return site.industry ? `${site.industry}, ${pages}` : pages;
}
