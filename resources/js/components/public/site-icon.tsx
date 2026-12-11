/**
 * SiteIcon
 *
 * A website's icon in a rounded square (spec 004). The file is the
 * 256x256 PNG the station found on the site, so it stays sharp at any
 * size used here. Until a site has one, its first letter stands in.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Sizes    - the three sizes in use
 * 2. SiteIcon - image or letter
 * ---------------------------------------------------------
 *
 * Used by: page-card, site-card, pages/sites/page, pages/sites/show
 */

import { cn } from '@/lib/utils';

// ──────────────────────────────────────────────
// 1. Sizes
// ──────────────────────────────────────────────
// sm in cards, md next to a page's site link, lg beside a site's title.
const SIZES = {
    sm: 'size-8 rounded-sm text-caption',
    md: 'size-6 rounded-xs text-caption',
    lg: 'size-14 rounded-md text-h3',
} as const;

// ──────────────────────────────────────────────
// 2. SiteIcon
// ──────────────────────────────────────────────
// The icon sits next to the site's name, which already says what it is,
// so it is decorative for screen readers (alt="").
export default function SiteIcon({
    name,
    icon,
    size = 'sm',
    className,
}: {
    name: string;
    icon: string | null;
    size?: keyof typeof SIZES;
    className?: string;
}) {
    const box = cn(
        'shrink-0 overflow-hidden border border-line',
        SIZES[size],
        className,
    );

    if (icon) {
        return (
            <img
                src={icon}
                alt=""
                width={256}
                height={256}
                loading="lazy"
                decoding="async"
                className={cn(box, 'bg-surface object-contain')}
            />
        );
    }

    return (
        <span
            aria-hidden="true"
            className={cn(
                box,
                'flex items-center justify-center bg-surface-muted text-ink-muted uppercase',
            )}
        >
            {name.charAt(0)}
        </span>
    );
}
