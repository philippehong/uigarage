/**
 * FilterBar
 *
 * The browse filter bar for /pages, /sites and /sections, as approved in the Hub
 * design (2026-12-10, rebuilt after the 2026-12-12 audit): one bar with
 * the device switch, the "Says" pill of a word search, one pill per
 * category (Section type first) and "Search all filters" on the right.
 * Each pill opens a menu with a search box for long lists, values with
 * counts, and Clear and Done. Under the bar: the result count, the
 * picked values as removable tags and the sort.
 *
 * On phones the pills fold into one "Filters" pill that opens
 * FilterSheet (a bottom sheet). Several values can be picked per
 * category (spec 004). Every value is a plain link, so filters work
 * before JavaScript loads.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types          - props
 * 2. FilterBar      - categories, the bar (or phone sheet), the status line
 * 3. DeviceSwitch   - desktop, tablet, phone, as links
 * 4. SaysPill       - the word search as a filled pill with its remove link
 * 5. FilterPill     - one category menu: search, values, Clear, Done
 * 6. pillLabel()    - "Color", "Color: Blue", "Color: Blue +2"
 * 7. groupOptions() - industries under their parent, fonts under their source
 * 8. StatusLine     - count, removable tags, Clear all, sort
 * 9. nounFor()      - site, page or section
 * ---------------------------------------------------------
 *
 * Dependencies: ui/popover (Radix), filter-sheet, global-search provider,
 * lucide-react, lib/browse-url
 * Data source: filters prop from PageBrowseController / SiteBrowseController
 */

import { Link } from '@inertiajs/react';
import {
    Check,
    ChevronDown,
    Monitor,
    ScanText,
    Search,
    Smartphone,
    Tablet,
    X,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import FilterSheet from '@/components/public/filter-sheet';
import type {
    SheetCategory,
    SheetItem,
} from '@/components/public/filter-sheet';
import { useOptionalGlobalSearch } from '@/components/public/global-search/search-provider';
import {
    Popover,
    PopoverClose,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import {
    buildHref,
    clearCategoryHref,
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
    BrowseSort,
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
    // websites, on /pages and /sections the words in screenshots (spec 005).
    search?: string | null;
    // The device the cards show, kept on /pages and /sections.
    device?: Device | null;
    // The /pages order. /sites has no sort, so it passes nothing.
    sort?: BrowseSort | null;
};

// The same shape the phone sheet uses, so both read one list.
type MenuItem = SheetItem;

type Category = SheetCategory & { clearHref: string };

// A menu gets a search box from this many values, like the phone sheet.
const SEARCH_FROM = 9;

// ──────────────────────────────────────────────
// 2. FilterBar
// ──────────────────────────────────────────────
export default function FilterBar({
    filters,
    total,
    target = 'pages',
    search = null,
    device = null,
    sort = null,
}: FilterBarProps) {
    const { active, options, types } = filters;
    const globalSearch = useOptionalGlobalSearch();
    const asItem =
        (name: FilterName) =>
        (option: FilterOption): MenuItem & { group?: string | null } => ({
            key: option.slug,
            label: option.name,
            text: option.name,
            href: toggleHref(
                target,
                active,
                name,
                option.slug,
                search,
                device,
                sort,
            ),
            count: option.count,
            picked: (active[name] ?? []).some(
                (item) => item.slug === option.slug,
            ),
            group: option.group,
            swatch: option.swatch,
        });
    const clearOne = (name: FilterName) =>
        clearCategoryHref(target, active, name, search, device, sort);

    // Every category once, for both the desktop pills and the phone
    // sheet. Section type comes first: it is what people look for most.
    const categories: Category[] = [];
    const sections = options.sections ?? [];

    if (sections.length > 0 || (active.section ?? []).length > 0) {
        categories.push({
            name: 'section',
            label: 'Section type',
            picked: active.section ?? [],
            groups: groupOptions(sections.map(asItem('section'))),
            clearHref: clearOne('section'),
        });
    }

    categories.push(
        {
            name: 'type',
            label: 'Page type',
            picked: active.type,
            groups: [{ name: null, items: types.map(asItem('type')) }],
            clearHref: clearOne('type'),
        },
        {
            name: 'industry',
            label: 'Industry',
            picked: active.industry,
            groups: groupOptions(options.industries.map(asItem('industry'))),
            clearHref: clearOne('industry'),
        },
        {
            name: 'style',
            label: 'Style',
            picked: active.style,
            // Mood, Era and movement, Technique, Layout (server order).
            groups: groupOptions(options.styles.map(asItem('style'))),
            clearHref: clearOne('style'),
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
            clearHref: clearOne('color'),
        },
    );

    // Only once a capture found fonts (spec 006), so the bar never shows
    // a pill with an empty menu.
    if (options.fonts.length > 0 || (active.font ?? []).length > 0) {
        categories.push({
            name: 'font',
            label: 'Font',
            picked: active.font ?? [],
            groups: groupOptions(options.fonts.map(asItem('font'))),
            clearHref: clearOne('font'),
        });
    }

    // /pages and /sections show screenshots, so they have a device and
    // a word search. /sites searches websites by name instead.
    const showsScreens = target !== 'sites';
    const hasPicks =
        FILTER_ORDER.some((name) => (active[name] ?? []).length > 0) ||
        (showsScreens && Boolean(search));
    const wordSearch = showsScreens ? search : null;

    return (
        <div className="grid grid-cols-[minmax(0,1fr)] gap-4">
            {/* Phones: one "Filters" pill that opens a bottom sheet. */}
            <div className="md:hidden">
                <FilterSheet
                    categories={categories}
                    total={total}
                    noun={nounFor(target)}
                    clearHref={
                        hasPicks
                            ? clearHref(
                                  target,
                                  target === 'sites' ? search : null,
                                  device,
                                  sort,
                              )
                            : null
                    }
                />
            </div>
            {/* Tablets and up: the one bar of the Hub design. */}
            <div
                role="toolbar"
                aria-label="Filters"
                className="hidden items-center gap-2 rounded-[28px] border border-line bg-surface p-2 shadow-rest md:flex"
            >
                <div className="flex min-w-0 flex-1 items-center gap-2 overflow-x-auto whitespace-nowrap">
                    {showsScreens ? (
                        <>
                            <DeviceSwitch
                                target={target}
                                filters={filters}
                                search={search}
                                device={device}
                                sort={sort}
                            />
                            <span
                                aria-hidden="true"
                                className="mx-1 h-6 w-px shrink-0 bg-line"
                            />
                        </>
                    ) : null}
                    {wordSearch ? (
                        <SaysPill
                            word={wordSearch}
                            removeHref={buildHref(
                                target,
                                stateOf(active, null, device, sort),
                            )}
                        />
                    ) : null}
                    {categories.map((category) => (
                        <FilterPill key={category.name} category={category} />
                    ))}
                </div>
                {globalSearch ? (
                    <button
                        type="button"
                        onClick={globalSearch.open}
                        aria-haspopup="dialog"
                        className="ml-auto inline-flex h-10 shrink-0 items-center gap-2 rounded-pill bg-surface-muted pr-2 pl-4 text-label text-ink transition-colors duration-150 hover:bg-surface-sunken focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                    >
                        <Search
                            aria-hidden="true"
                            strokeWidth={1.75}
                            className="size-4"
                        />
                        Search all filters
                        <kbd
                            aria-hidden="true"
                            className="inline-grid size-6 place-items-center rounded-xs border border-line bg-surface font-sans text-caption text-ink-muted"
                        >
                            /
                        </kbd>
                    </button>
                ) : null}
            </div>
            <StatusLine
                filters={filters}
                total={total}
                target={target}
                search={search}
                device={device}
                sort={sort}
            />
        </div>
    );
}

// ──────────────────────────────────────────────
// 3. DeviceSwitch
// ──────────────────────────────────────────────
// Links, not buttons: the server picks each card's image for the device,
// and the choice stays in the URL so it can be shared. No device in the
// URL reads as desktop, the default card.
const DEVICES: { key: Device; label: string; icon: LucideIcon }[] = [
    { key: 'desktop', label: 'Desktop', icon: Monitor },
    { key: 'tablet', label: 'Tablet', icon: Tablet },
    { key: 'mobile', label: 'Mobile', icon: Smartphone },
];

function DeviceSwitch({
    target,
    filters,
    search,
    device,
    sort,
}: {
    target: BrowseTarget;
    filters: BrowseFilters;
    search: string | null;
    device: Device | null;
    sort: BrowseSort | null;
}) {
    const current = device ?? 'desktop';

    return (
        <nav
            aria-label="Device"
            className="inline-flex shrink-0 gap-1 rounded-pill bg-surface-muted p-1"
        >
            {DEVICES.map((item) => {
                const Icon = item.icon;
                const isCurrent = item.key === current;

                return (
                    <Link
                        key={item.key}
                        href={buildHref(
                            target,
                            stateOf(
                                filters.active,
                                search,
                                item.key === 'desktop' ? null : item.key,
                                sort,
                            ),
                        )}
                        preserveScroll
                        aria-current={isCurrent ? 'true' : undefined}
                        title={item.label}
                        className={cn(
                            'inline-grid h-8 w-10 place-items-center rounded-pill transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none',
                            isCurrent
                                ? 'bg-surface text-ink shadow-rest'
                                : 'text-ink-muted hover:text-ink',
                        )}
                    >
                        <Icon
                            aria-hidden="true"
                            strokeWidth={1.75}
                            className="size-4"
                        />
                        <span className="sr-only">{item.label}</span>
                    </Link>
                );
            })}
        </nav>
    );
}

// ──────────────────────────────────────────────
// 4. SaysPill
// ──────────────────────────────────────────────
// Filled in the brand colour so the word reads as the main filter, the
// same pill the page view shows when the person arrives there.
export function SaysPill({
    word,
    removeHref,
    removeLabel,
}: {
    word: string;
    removeHref: string;
    removeLabel?: string;
}) {
    return (
        <span className="inline-flex h-10 shrink-0 items-center gap-2 rounded-pill bg-brand pr-1 pl-4 text-label text-on-brand">
            <ScanText
                aria-hidden="true"
                strokeWidth={1.75}
                className="size-4"
            />
            <span className="max-w-60 truncate">Says: {word}</span>
            <Link
                href={removeHref}
                preserveScroll
                aria-label={removeLabel ?? `Remove the words ${word}`}
                className="inline-grid size-8 place-items-center rounded-pill transition-colors duration-150 hover:bg-brand-hover focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
            >
                <X aria-hidden="true" className="size-4" />
            </Link>
        </span>
    );
}

// ──────────────────────────────────────────────
// 5. FilterPill
// ──────────────────────────────────────────────
// A category with no values (nothing published yet) shows a disabled
// pill instead of an empty menu. Each value is a link; the Inertia visit
// keeps component state (preserveState), so the menu stays open for the
// next pick. Done closes it; Clear empties only this category.
function FilterPill({ category }: { category: Category }) {
    const [query, setQuery] = useState('');
    const all = category.groups.flatMap((group) => group.items);
    const isEmpty = all.length === 0;
    const needle = query.trim().toLowerCase();
    const groups = category.groups
        .map((group) => ({
            name: group.name,
            items: group.items.filter((item) =>
                item.text.toLowerCase().includes(needle),
            ),
        }))
        .filter((group) => group.items.length > 0);
    const noun = category.label.toLowerCase();

    return (
        <Popover onOpenChange={(open) => (open ? null : setQuery(''))}>
            <PopoverTrigger
                disabled={isEmpty}
                className={cn(
                    'group inline-flex h-10 shrink-0 items-center gap-2 rounded-pill border px-4 text-label transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:ring-offset-2 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50',
                    'data-[state=open]:border-inverse data-[state=open]:bg-inverse data-[state=open]:text-on-inverse',
                    category.picked.length > 0
                        ? 'border-transparent bg-brand-soft text-on-brand-soft'
                        : 'border-line bg-surface text-ink hover:bg-surface-muted',
                )}
            >
                {pillLabel(category.label, category.picked)}
                <ChevronDown
                    aria-hidden="true"
                    className="size-4 transition-transform duration-150 ease-out group-data-[state=open]:rotate-180"
                />
            </PopoverTrigger>
            <PopoverContent
                aria-label={`${category.label} filter`}
                className="flex max-h-[min(32rem,calc(100dvh-8rem))] w-80 flex-col gap-2 rounded-lg p-3"
            >
                {all.length >= SEARCH_FROM ? (
                    <label className="flex h-11 shrink-0 items-center gap-3 rounded-pill bg-surface-muted px-4 text-ink-muted focus-within:ring-2 focus-within:ring-focus-ring">
                        <Search aria-hidden="true" className="size-4" />
                        <span className="sr-only">Search {noun}</span>
                        <input
                            type="search"
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                            placeholder={`Search ${all.length} ${noun}s`}
                            className="h-11 min-w-0 flex-1 bg-transparent text-body text-ink placeholder:text-ink-subtle focus:outline-none [&::-webkit-search-cancel-button]:hidden"
                        />
                    </label>
                ) : null}
                <div className="min-h-0 flex-1 overflow-y-auto overscroll-contain">
                    {groups.length === 0 ? (
                        <p className="px-3 py-2 text-small text-ink-muted">
                            No {noun} matches "{query.trim()}".
                        </p>
                    ) : null}
                    {groups.map((group, index) => (
                        <div key={group.name ?? `group-${index}`}>
                            {group.name ? (
                                <p className="px-3 pt-3 pb-1 text-caption text-ink-subtle">
                                    {group.name}
                                </p>
                            ) : null}
                            <ul>
                                {group.items.map((item) => (
                                    <li key={item.key}>
                                        <Link
                                            href={item.href}
                                            preserveScroll
                                            preserveState
                                            role="menuitemcheckbox"
                                            aria-checked={item.picked}
                                            className="flex min-h-11 w-full items-center gap-3 rounded-sm px-3 text-small hover:bg-surface-muted focus-visible:bg-surface-muted focus-visible:outline-none"
                                        >
                                            <span
                                                aria-hidden="true"
                                                className={cn(
                                                    'flex size-5 shrink-0 items-center justify-center rounded-xs border-[1.5px]',
                                                    item.picked
                                                        ? 'border-ink bg-ink text-surface'
                                                        : 'border-line-strong bg-surface',
                                                )}
                                            >
                                                {item.picked ? (
                                                    <Check
                                                        strokeWidth={2.5}
                                                        className="size-3.5"
                                                    />
                                                ) : null}
                                            </span>
                                            <span className="min-w-0 flex-1 truncate">
                                                {item.label}
                                            </span>
                                            <span className="text-caption text-ink-subtle tabular-nums">
                                                {item.count.toLocaleString(
                                                    'en-US',
                                                )}
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ))}
                </div>
                <div className="flex shrink-0 items-center justify-end gap-2 border-t border-line pt-3">
                    {category.picked.length > 0 ? (
                        <Link
                            href={category.clearHref}
                            preserveScroll
                            preserveState
                            className="inline-flex h-10 items-center rounded-pill px-4 text-label text-ink hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                        >
                            Clear
                        </Link>
                    ) : null}
                    <PopoverClose className="inline-flex h-10 items-center rounded-pill bg-brand px-5 text-label text-on-brand hover:bg-brand-hover focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:ring-offset-2 focus-visible:outline-none">
                        Done
                    </PopoverClose>
                </div>
            </PopoverContent>
        </Popover>
    );
}

// ──────────────────────────────────────────────
// 6. pillLabel()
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
// 7. groupOptions()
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
// 8. StatusLine
// ──────────────────────────────────────────────
// Count on the left, sort on the right, as in the Hub design. One tag
// per picked value, each removing only itself. The word search sits in
// the bar on wide screens, so its tag here shows on phones only. The
// count is a polite live region, so screen reader users hear "12 sites"
// after a filter change (DESIGN.md section 11).
function StatusLine({
    filters,
    total,
    target,
    search,
    device,
    sort,
}: {
    filters: BrowseFilters;
    total: number;
    target: BrowseTarget;
    search: string | null;
    device: Device | null;
    sort: BrowseSort | null;
}) {
    const picked = FILTER_ORDER.flatMap((filter) =>
        (filters.active[filter] ?? []).map((item) => ({
            filter,
            slug: item.slug,
            label: item.name,
        })),
    );
    const noun = nounFor(target);
    const wordTag = target !== 'sites' && search ? search : null;
    const keepSearch = target === 'sites' ? search : null;

    return (
        <div className="flex flex-wrap items-center justify-between gap-3">
            <div className="flex min-w-0 flex-wrap items-center gap-2">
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
                            stateOf(filters.active, null, device, sort),
                        )}
                        preserveScroll
                        aria-label={`Remove the words ${wordTag}`}
                        className="inline-flex h-8 items-center gap-1 rounded-pill bg-brand px-3 text-caption text-on-brand md:hidden"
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
                            sort,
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
                        href={clearHref(target, keepSearch, device, sort)}
                        preserveScroll
                        className="rounded-pill px-2 text-label text-ink-muted underline-offset-4 hover:text-ink hover:underline"
                    >
                        Clear all
                    </Link>
                ) : null}
            </div>
            {target === 'pages' && sort ? (
                <SortLinks
                    filters={filters}
                    search={search}
                    device={device}
                    sort={sort}
                />
            ) : null}
        </div>
    );
}

// Two links in a segmented pill rather than a <select>: they work
// without JavaScript and each is a real URL.
function SortLinks({
    filters,
    search,
    device,
    sort,
}: {
    filters: BrowseFilters;
    search: string | null;
    device: Device | null;
    sort: BrowseSort;
}) {
    const choices: { key: BrowseSort; label: string }[] = [
        { key: 'newest', label: 'Newest' },
        { key: 'az', label: 'A to Z' },
    ];

    return (
        <nav
            aria-label="Sort"
            className="inline-flex shrink-0 gap-1 rounded-pill bg-surface-muted p-1"
        >
            {choices.map((choice) => (
                <Link
                    key={choice.key}
                    href={buildHref(
                        'pages',
                        stateOf(filters.active, search, device, choice.key),
                    )}
                    preserveScroll
                    aria-current={choice.key === sort ? 'true' : undefined}
                    className={cn(
                        'inline-flex h-8 items-center rounded-pill px-4 text-label transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none',
                        choice.key === sort
                            ? 'bg-surface text-ink shadow-rest'
                            : 'text-ink-muted hover:text-ink',
                    )}
                >
                    {choice.label}
                </Link>
            ))}
        </nav>
    );
}

// ──────────────────────────────────────────────
// 9. nounFor()
// ──────────────────────────────────────────────
// What the result count counts: "12 sites", "40 pages", "96 sections".
function nounFor(target: BrowseTarget): string {
    return target === 'sites'
        ? 'site'
        : target === 'sections'
          ? 'section'
          : 'page';
}
