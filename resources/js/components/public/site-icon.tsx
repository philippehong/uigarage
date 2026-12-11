/**
 * SiteIcon
 *
 * A website's icon in a rounded square: the stored 256x256 PNG when the
 * website has one, otherwise its first letter. Used on cards, the website
 * page and the page view, so every place shows the same thing.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Sizes    - the three sizes in use
 * 2. SiteIcon - image or letter fallback
 * ---------------------------------------------------------
 *
 * Data source: App\Http\Presenters\PageCardPresenter::icon()
 */

import { useState } from 'react';
import { cn } from '@/lib/utils';

// ──────────────────────────────────────────────
// 1. Sizes
// ──────────────────────────────────────────────
// sm on cards and the page header, lg next to the website title. The
// icon file is 256 px, so it stays sharp at 64 px on 3x screens too.
const SIZES = {
    sm: 'size-8 rounded-md text-caption',
    md: 'size-10 rounded-md text-label',
    lg: 'size-16 rounded-lg text-h3',
} as const;

// ──────────────────────────────────────────────
// 2. SiteIcon
// ──────────────────────────────────────────────
// The icon is decoration next to the website name, so it has empty alt
// text. A broken image falls back to the letter instead of a broken box.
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
    const [failed, setFailed] = useState(false);
    const base = cn(
        'flex shrink-0 items-center justify-center overflow-hidden border border-line',
        SIZES[size],
        className,
    );

    if (icon && !failed) {
        return (
            <span aria-hidden="true" className={cn(base, 'bg-surface')}>
                <img
                    src={icon}
                    alt=""
                    width={256}
                    height={256}
                    loading="lazy"
                    decoding="async"
                    onError={() => setFailed(true)}
                    className="size-full object-contain"
                    data-testid="site-icon-image"
                />
            </span>
        );
    }

    return (
        <span
            aria-hidden="true"
            className={cn(base, 'bg-surface-muted text-ink-muted uppercase')}
            data-testid="site-icon-letter"
        >
            {name.charAt(0)}
        </span>
    );
}
