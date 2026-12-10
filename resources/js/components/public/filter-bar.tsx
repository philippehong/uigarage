/**
 * FilterBar
 *
 * The hub filter bar: one pill per category, each opening a menu of
 * values with counts. Every value is a plain link, so filters work
 * before JavaScript loads. Active filters show as removable tags.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types          - props
 * 2. FilterBar      - the pill row and the active tags
 * 3. FilterPill     - one category menu
 * 4. groupOptions() - industries grouped under their parent
 * 5. ActiveTags     - removable tags, Clear all, live result count
 * ---------------------------------------------------------
 *
 * Dependencies: ui/dropdown-menu (Radix), lucide-react
 * Data source: filters and types props from SectionHubController
 */

import { Link } from '@inertiajs/react';
import { ChevronDown, X } from 'lucide-react';
import type { ReactNode } from 'react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { clearHref, hubHref, swatchStyle } from '@/lib/hub-url';
import { cn } from '@/lib/utils';
import type {
    FilterKey,
    FilterOption,
    HubFilters,
    TypeOption,
} from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
type FilterBarProps = {
    filters: HubFilters;
    types: TypeOption[];
    currentType: string | null;
    total: number;
};

type MenuItem = { key: string; label: ReactNode; href: string; count: number };

// ──────────────────────────────────────────────
// 2. FilterBar
// ──────────────────────────────────────────────
export default function FilterBar({
    filters,
    types,
    currentType,
    total,
}: FilterBarProps) {
    const { active, options, baseUrl } = filters;
    const linkFor = (key: FilterKey, slug: string | null) =>
        hubHref(baseUrl, active, key, slug);
    const asItems = (key: FilterKey, values: FilterOption[]): MenuItem[] =>
        values.map((option) => ({
            key: option.slug,
            label: option.name,
            href: linkFor(key, option.slug),
            count: option.count,
        }));

    return (
        <div className="grid grid-cols-[minmax(0,1fr)] gap-4">
            <div
                role="toolbar"
                aria-label="Filters"
                className="flex gap-2 overflow-x-auto pb-1 whitespace-nowrap"
            >
                <FilterPill
                    label="Section type"
                    activeLabel={
                        types.find((type) => type.slug === currentType)?.name
                    }
                    groups={groupOptions(
                        types.map((type) => ({
                            ...type,
                            key: type.slug,
                            label: type.name,
                        })),
                    )}
                />
                <FilterPill
                    label="Industry"
                    activeLabel={active.industry?.name}
                    groups={groupOptions(
                        options.industries.map((option) => ({
                            ...option,
                            key: option.slug,
                            label: option.name,
                            href: linkFor('industry', option.slug),
                        })),
                    )}
                />
                <FilterPill
                    label="Style"
                    activeLabel={active.style?.name}
                    groups={[
                        { name: null, items: asItems('style', options.styles) },
                    ]}
                />
                <FilterPill
                    label="Color"
                    activeLabel={active.color?.name}
                    groups={[
                        {
                            name: null,
                            items: options.colors.map((option) => ({
                                key: option.slug,
                                href: linkFor('color', option.slug),
                                count: option.count,
                                label: (
                                    <span className="flex items-center gap-2">
                                        <span
                                            aria-hidden="true"
                                            className="size-4 rounded-pill border border-line"
                                            style={swatchStyle(option.swatch)}
                                        />
                                        {option.name}
                                    </span>
                                ),
                            })),
                        },
                    ]}
                />
                <FilterPill
                    label="Device"
                    activeLabel={active.device?.name}
                    groups={[
                        {
                            name: null,
                            items: asItems('device', options.devices),
                        },
                    ]}
                />
            </div>
            <ActiveTags
                filters={filters}
                total={total}
                removeHref={(key) => linkFor(key, null)}
            />
        </div>
    );
}

// ──────────────────────────────────────────────
// 3. FilterPill
// ──────────────────────────────────────────────
// A category with no values (nothing published yet) shows a disabled
// pill instead of an empty menu.
function FilterPill({
    label,
    activeLabel,
    groups,
}: {
    label: string;
    activeLabel?: string;
    groups: { name: string | null; items: MenuItem[] }[];
}) {
    const isEmpty = groups.every((group) => group.items.length === 0);

    return (
        <DropdownMenu modal={false}>
            <DropdownMenuTrigger
                disabled={isEmpty}
                className={cn(
                    'inline-flex h-10 shrink-0 items-center gap-2 rounded-pill border px-4 text-label transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:ring-offset-2 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50',
                    activeLabel
                        ? 'border-transparent bg-brand-soft text-on-brand-soft'
                        : 'border-line bg-surface text-ink hover:bg-surface-muted',
                )}
            >
                {activeLabel ? `${label}: ${activeLabel}` : label}
                <ChevronDown aria-hidden="true" className="size-4" />
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="start"
                className="max-h-80 w-64 overflow-y-auto rounded-md border border-line bg-surface p-2 text-ink shadow-pop"
            >
                {groups.map((group, index) => (
                    <div key={group.name ?? `group-${index}`}>
                        {group.name ? (
                            <DropdownMenuLabel className="px-2 pt-2 pb-1 text-caption text-ink-subtle">
                                {group.name}
                            </DropdownMenuLabel>
                        ) : null}
                        {group.items.map((item) => (
                            <DropdownMenuItem
                                key={item.key}
                                asChild
                                className="rounded-sm px-2 py-2 text-small focus:bg-surface-muted"
                            >
                                <Link
                                    href={item.href}
                                    preserveScroll
                                    className="flex w-full items-center justify-between gap-3"
                                >
                                    <span className="truncate">
                                        {item.label}
                                    </span>
                                    <span className="text-caption text-ink-subtle tabular-nums">
                                        {item.count.toLocaleString('en-US')}
                                    </span>
                                </Link>
                            </DropdownMenuItem>
                        ))}
                    </div>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

// ──────────────────────────────────────────────
// 4. groupOptions()
// ──────────────────────────────────────────────
// Keeps the order the server sent and starts a new heading whenever the
// parent changes, so "Finance" holds Payments, Banking and so on.
export function groupOptions(
    items: (MenuItem & { group?: string | null })[],
): { name: string | null; items: MenuItem[] }[] {
    const groups: { name: string | null; items: MenuItem[] }[] = [];

    for (const item of items) {
        const name = item.group ?? null;
        const last = groups.at(-1);

        if (last && last.name === name) {
            last.items.push(item);
        } else {
            groups.push({ name, items: [item] });
        }
    }

    return groups;
}

// ──────────────────────────────────────────────
// 5. ActiveTags
// ──────────────────────────────────────────────
// The result count sits in a polite live region, so screen reader users
// hear "12 sections" after a filter change (DESIGN.md section 11).
function ActiveTags({
    filters,
    total,
    removeHref,
}: {
    filters: HubFilters;
    total: number;
    removeHref: (key: FilterKey) => string;
}) {
    const picked = (Object.keys(filters.active) as FilterKey[]).filter(
        (key) => filters.active[key] !== null,
    );

    return (
        <div className="flex flex-wrap items-center gap-2">
            <span
                aria-live="polite"
                className="mr-2 text-label text-ink tabular-nums"
            >
                {total.toLocaleString('en-US')}{' '}
                {total === 1 ? 'section' : 'sections'}
            </span>
            {picked.map((key) => (
                <Link
                    key={key}
                    href={removeHref(key)}
                    preserveScroll
                    aria-label={`Remove ${filters.active[key]?.name}`}
                    className="inline-flex h-8 items-center gap-1 rounded-pill bg-brand-soft px-3 text-caption text-on-brand-soft"
                >
                    {filters.active[key]?.name}
                    <X aria-hidden="true" className="size-4" />
                </Link>
            ))}
            {picked.length > 0 ? (
                <Link
                    href={clearHref(filters.baseUrl)}
                    preserveScroll
                    className="rounded-pill px-2 text-label text-ink-muted underline-offset-4 hover:text-ink hover:underline"
                >
                    Clear all
                </Link>
            ) : null}
        </div>
    );
}
