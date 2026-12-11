/**
 * FilterIcon
 *
 * One Lucide icon per filter type in the global search (spec 005), so a
 * person can tell a website from a style at a glance in the rail, the
 * suggestion rows and the picked pills. Icons are one colour: the shape
 * does the work. A colour value shows its swatch instead of the drop.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types         - the filter types and the device list
 * 2. SEARCH_TYPES  - label, plural and icon per type, in rail order
 * 3. FilterIcon    - the icon, or a swatch dot for a colour value
 * ---------------------------------------------------------
 *
 * Dependencies: lucide-react, lib/browse-url (swatchStyle)
 * Used by: global-search/search-dialog.tsx
 */

import {
    Building2,
    Droplet,
    FileText,
    Globe,
    Hash,
    Monitor,
    Rows3,
    ScanText,
    Search,
    Smartphone,
    Sparkles,
    Tablet,
    Type,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { swatchStyle } from '@/lib/browse-url';
import { cn } from '@/lib/utils';
import type { Device } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
// "type" is the page type, named as in the /pages URL (?type=pricing).
export type SearchType =
    | 'site'
    | 'section'
    | 'type'
    | 'industry'
    | 'color'
    | 'style'
    | 'font'
    | 'keyword';

// "text" is the word search: words in the screenshot and its page copy.
export type TokenType = SearchType | 'text';

export const DEVICES: { key: Device; label: string; icon: LucideIcon }[] = [
    { key: 'desktop', label: 'Desktop', icon: Monitor },
    { key: 'tablet', label: 'Tablet', icon: Tablet },
    { key: 'mobile', label: 'Mobile', icon: Smartphone },
];

// ──────────────────────────────────────────────
// 2. SEARCH_TYPES
// ──────────────────────────────────────────────
// The order matches the server's SearchSuggestions::GROUPS, so the rail
// and the grouped list read the same way.
export const SEARCH_TYPES: {
    key: SearchType;
    label: string;
    plural: string;
    icon: LucideIcon;
}[] = [
    { key: 'site', label: 'Website', plural: 'Websites', icon: Globe },
    {
        key: 'section',
        label: 'Section type',
        plural: 'Section types',
        icon: Rows3,
    },
    { key: 'type', label: 'Page type', plural: 'Page types', icon: FileText },
    {
        key: 'industry',
        label: 'Industry',
        plural: 'Industries',
        icon: Building2,
    },
    { key: 'color', label: 'Color', plural: 'Colors', icon: Droplet },
    { key: 'style', label: 'Style', plural: 'Styles', icon: Sparkles },
    { key: 'font', label: 'Font', plural: 'Fonts', icon: Type },
    { key: 'keyword', label: 'Keyword', plural: 'Keywords', icon: Hash },
];

const ICONS: Record<TokenType | 'all', LucideIcon> = {
    all: Search,
    text: ScanText,
    ...Object.fromEntries(SEARCH_TYPES.map((item) => [item.key, item.icon])),
} as Record<TokenType | 'all', LucideIcon>;

export function typeLabel(type: TokenType): string {
    if (type === 'text') {
        return 'Words in screenshots';
    }

    return SEARCH_TYPES.find((item) => item.key === type)?.label ?? type;
}

// ──────────────────────────────────────────────
// 3. FilterIcon
// ──────────────────────────────────────────────
// Decoration only: the label next to it says the same thing, so screen
// readers skip it.
export default function FilterIcon({
    type,
    swatch = null,
    size = 16,
    className,
}: {
    type: TokenType | 'all';
    swatch?: string | null;
    size?: number;
    className?: string;
}) {
    if (type === 'color' && swatch) {
        return (
            <span
                aria-hidden="true"
                data-swatch={swatch}
                style={{ ...swatchStyle(swatch), width: size, height: size }}
                className={cn(
                    'inline-block shrink-0 rounded-pill ring-1 ring-line-strong/40 ring-inset',
                    className,
                )}
            />
        );
    }

    const Icon = ICONS[type];

    return (
        <Icon
            aria-hidden="true"
            data-icon={type}
            size={size}
            strokeWidth={1.75}
            className={cn('shrink-0', className)}
        />
    );
}
