/**
 * FilterBar
 *
 * The browse filter bar for /pages and /sites: one pill per category,
 * each opening a menu of values with counts. On phones the pills fold
 * into one "Filters" pill that opens FilterSheet (a bottom sheet). Several values can be picked
 * per category (spec 004): each value is a checkbox-style link that
 * adds or removes it, and the menu stays open between picks. Every value
 * is still a plain link, so filters work before JavaScript loads.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types          - props
 * 2. FilterBar      - categories, the pill row (or phone sheet), active tags
 * 3. FilterPill     - one category menu
 * 4. pillLabel()    - "Color", "Color: Blue", "Color: Blue +2"
 * 5. groupOptions() - industries under their parent, fonts under their source
 * 6. ActiveTags     - removable tags, Clear all, live result count
 * ---------------------------------------------------------
 *
 * Dependencies: ui/dropdown-menu (Radix), filter-sheet, lucide-react, lib/browse-url
 * Data source: filters prop from PageBrowseController / SiteBrowseController
 */

import { Link } from '@inertiajs/react';
import { Check, ChevronDown, X } from 'lucide-react';
import FilterSheet from '@/components/public/filter-sheet';
import type {
    SheetCategory,
    SheetItem,
} from '@/components/public/filter-sheet';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    buildHref,
    clearHref,
    FILTER_ORDER,
    stateOf,
    swatchStyle,
    toggleHref,
} from '@/lib/browse-url';
import type { FilterName } from '@/lib/browse-url';
import { cn } from '@/lib/utils';
import type {
    BrowseFilters,
    BrowseTarget,
    Device,
    FilterOption,
} from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
type FilterBarProps = {
    filters: BrowseFilters;
    total: number;
    target?: BrowseTarget;
    // The search text, kept in every filter link. On /sites it searches
    // websites, on /pages the words in screenshots (spec 005).
    search?: string | null;
    // The device picked in the global search, kept on /pages.
    device?: Device | null;
};

// The same shape the phone sheet uses, so both read one list.
type MenuItem = SheetItem;

// ──────────────────────────────────────────────
// 2. FilterBar
// ──────────────────────────────────────────────
export default function FilterBar({
    filters,
    total,
    target = 'pages',
    search = null,
    device = null,
}: FilterBarProps) {
    const { active, options, types } = filters;
    const asItem =
        (name: FilterName) =>
        (option: FilterOption): MenuItem & { group?: string | null } => ({
            key: option.slug,
            label: option.name,
            text: option.name,
            href: toggleHref(target, active, name, option.slug, search, device),
            count: option.count,
            picked: (active[name] ?? []).some(
                (item) => item.slug === option.slug,
            ),
            group: option.group,
            swatch: option.swatch,
        });

    // Every category once, for both the desktop pills and the phone sheet.
    const categories: SheetCategory[] = [
        {
            name: 'type',
            label: 'Page type',
            picked: active.type,
            groups: [{ name: null, items: types.map(asItem('type')) }],
        },
        {
            name: 'industry',
            label: 'Industry',
            picked: active.industry,
            groups: groupOptions(options.industries.map(asItem('industry'))),
        },
        {
            name: 'style',
            label: 'Style',
            picked: active.style,
            groups: [
                { name: null, items: options.styles.map(asItem('style')) },
            ],
        },
        {
            name: 'color',
            label: 'Color',
            picked: active.color,
            swatches: true,
            groups: [
                {
                    name: null,
                    items: options.colors.map((option) => ({
                        ...asItem('color')(option),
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
            ],
        },
    ];

    // Only once a capture found fonts (spec 006), so the bar never shows
    // a pill with an empty menu.
    if (options.fonts.length > 0 || (active.font ?? []).length > 0) {
        categories.push({
            name: 'font',
            label: 'Font',
            picked: active.font ?? [],
            groups: groupOptions(options.fonts.map(asItem('font'))),
        });
    }

    const hasPicks =
        FILTER_ORDER.some((name) => (active[name] ?? []).length > 0) ||
        (target === 'pages' && Boolean(search));

    return (
        <div className="grid grid-cols-[minmax(0,1fr)] gap-4">
            {/* Phones: one "Filters" pill that opens a bottom sheet. */}
            <div className="md:hidden">
                <FilterSheet
                    categories={categories}
                    total={total}
                    noun={target === 'sites' ? 'site' : 'page'}
                    clearHref={
                        hasPicks
                            ? clearHref(
                                  target,
                                  target === 'sites' ? search : null,
                                  device,
                              )
                            : null
                    }
                />
            </div>
            {/* Tablets and up: one pill per category. */}
            <div
                role="toolbar"
                aria-label="Filters"
                className="hidden gap-2 overflow-x-auto pb-1 whitespace-nowrap md:flex"
            >
                {categories.map((category) => (
                    <FilterPill
                        key={category.name}
                        label={category.label}
                        picked={category.picked}
                        groups={category.groups}
                    />
                ))}
            </div>
            <ActiveTags
                filters={filters}
                total={total}
                target={target}
                search={search}
                device={device}
            />
        </div>
    );
}

// ──────────────────────────────────────────────
// 3. FilterPill
// ──────────────────────────────────────────────
// A category with no values (nothing published yet) shows a disabled
// pill instead of an empty menu. Picking a value runs the link but
// cancels Radix's close (onSelect preventDefault), and the Inertia visit
// keeps component state, so the menu stays open for the next pick.
function FilterPill({
    label,
    picked,
    groups,
}: {
    label: string;
    picked: { name: string }[];
    groups: { name: string | null; items: MenuItem[] }[];
}) {
    const isEmpty = groups.every((group) => group.items.length === 0);

    return (
        <DropdownMenu modal={false}>
            <DropdownMenuTrigger
                disabled={isEmpty}
                className={cn(
                    'inline-flex h-10 shrink-0 items-center gap-2 rounded-pill border px-4 text-label transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:ring-offset-2 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50',
                    picked.length > 0
                        ? 'border-transparent bg-brand-soft text-on-brand-soft'
                        : 'border-line bg-surface text-ink hover:bg-surface-muted',
                )}
            >
                {pillLabel(label, picked)}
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
                                onSelect={(event) => event.preventDefault()}
                                className="rounded-sm px-2 py-2 text-small focus:bg-surface-muted"
                            >
                                <Link
                                    href={item.href}
                                    preserveScroll
                                    preserveState
                                    role="menuitemcheckbox"
                                    aria-checked={item.picked}
                                    className="flex w-full items-center gap-3"
                                >
                                    <span
                                        aria-hidden="true"
                                        className={cn(
                                            'flex size-4 shrink-0 items-center justify-center rounded-xs border',
                                            item.picked
                                                ? 'border-brand bg-brand text-on-brand'
                                                : 'border-line bg-surface',
                                        )}
                                    >
                                        {item.picked ? (
                                            <Check
                                                strokeWidth={2.5}
                                                className="size-3"
                                            />
                                        ) : null}
                                    </span>
                                    <span className="min-w-0 flex-1 truncate">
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
// 4. pillLabel()
// ──────────────────────────────────────────────
// Short enough to keep the pill row on one line on a phone.
export function pillLabel(label: string, picked: { name: string }[]): string {
    if (picked.length === 0) {
        return label;
    }

    const more = picked.length > 1 ? ` +${picked.length - 1}` : '';

    return `${label}: ${picked[0].name}${more}`;
}

// ──────────────────────────────────────────────
// 5. groupOptions()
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
// 6. ActiveTags
// ──────────────────────────────────────────────
// One tag per picked value, each removing only itself. The result count
// sits in a polite live region, so screen reader users hear "12 sites"
// after a filter change (DESIGN.md section 11).
function ActiveTags({
    filters,
    total,
    target,
    search,
    device,
}: {
    filters: BrowseFilters;
    total: number;
    target: BrowseTarget;
    search: string | null;
    device: Device | null;
}) {
    const picked = FILTER_ORDER.flatMap((filter) =>
        (filters.active[filter] ?? []).map((item) => ({
            filter,
            slug: item.slug,
            label: item.name,
        })),
    );
    const noun = target === 'sites' ? 'site' : 'page';
    // On /pages the word search is a filter like the others, so it gets a
    // tag and "Clear all" drops it. On /sites the search box shows it.
    const wordTag = target === 'pages' && search ? search : null;
    const keepSearch = target === 'sites' ? search : null;

    return (
        <div className="flex flex-wrap items-center gap-2">
            <span
                aria-live="polite"
                className="mr-2 text-label text-ink tabular-nums"
            >
                {total.toLocaleString('en-US')}{' '}
                {total === 1 ? noun : `${noun}s`}
            </span>
            {wordTag ? (
                <Link
                    href={buildHref(
                        target,
                        stateOf(filters.active, null, device),
                    )}
                    preserveScroll
                    aria-label={`Remove the words ${wordTag}`}
                    className="inline-flex h-8 items-center gap-1 rounded-pill bg-brand-soft px-3 text-caption text-on-brand-soft"
                >
                    Says: {wordTag}
                    <X aria-hidden="true" className="size-4" />
                </Link>
            ) : null}
            {picked.map((item) => (
                <Link
                    key={`${item.filter}-${item.slug}`}
                    href={toggleHref(
                        target,
                        filters.active,
                        item.filter,
                        item.slug,
                        search,
                        device,
                    )}
                    preserveScroll
                    aria-label={`Remove ${item.label}`}
                    className="inline-flex h-8 items-center gap-1 rounded-pill bg-brand-soft px-3 text-caption text-on-brand-soft"
                >
                    {item.label}
                    <X aria-hidden="true" className="size-4" />
                </Link>
            ))}
            {picked.length > 0 || wordTag ? (
                <Link
                    href={clearHref(target, keepSearch, device)}
                    preserveScroll
                    className="rounded-pill px-2 text-label text-ink-muted underline-offset-4 hover:text-ink hover:underline"
                >
                    Clear all
                </Link>
            ) : null}
        </div>
    );
}
