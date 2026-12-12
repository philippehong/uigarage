/**
 * FilterSheet
 *
 * The phone version of the browse filter bar (DESIGN.md "Pills and filter
 * bar"): one "Filters" pill opens a bottom sheet. The sheet lists every
 * category with what is picked in it; tapping one slides in its values
 * ("Drill-in", picked by Philippe 2026-12-12 from three mockups). Values
 * are plain links like on desktop, kept open between picks, and the
 * footer button closes the sheet on the updated results.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types           - a category as FilterBar builds it
 * 2. FilterSheet     - trigger pill, sheet shell, drag to close
 * 3. CategoryList    - the first pane: categories and their picks
 * 4. CategoryValues  - the second pane: search, rows or swatches
 * 5. pickedSummary() - "Blue, Green" or "Any"
 * 6. useDragToClose  - pull the handle down to close, like a native sheet
 * ---------------------------------------------------------
 *
 * Dependencies: @radix-ui/react-dialog (focus trap, Esc, scroll lock),
 * lucide-react, Inertia Link
 * @see resources/js/components/public/filter-bar.tsx - builds the categories
 */

import { Link } from '@inertiajs/react';
import * as Dialog from '@radix-ui/react-dialog';
import {
    Check,
    ChevronLeft,
    ChevronRight,
    SlidersHorizontal,
} from 'lucide-react';
import { useRef, useState } from 'react';
import type { PointerEvent as ReactPointerEvent, ReactNode } from 'react';
import { swatchStyle } from '@/lib/browse-url';
import type { FilterName } from '@/lib/browse-url';
import { cn } from '@/lib/utils';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
export type SheetItem = {
    key: string;
    label: ReactNode;
    // Plain text for search and for screen readers; the label can hold a swatch.
    text: string;
    href: string;
    count: number;
    picked: boolean;
    swatch?: string | null;
};

export type SheetCategory = {
    name: FilterName;
    label: string;
    picked: { name: string }[];
    groups: { name: string | null; items: SheetItem[] }[];
    // Colors show as a swatch grid instead of rows.
    swatches?: boolean;
};

type FilterSheetProps = {
    categories: SheetCategory[];
    total: number;
    noun: string;
    clearHref: string | null;
};

// Long lists (industries, fonts) get a search box; short ones do not need it.
const SEARCH_FROM = 9;

// ──────────────────────────────────────────────
// 2. FilterSheet
// ──────────────────────────────────────────────
// `drilled` is the open category. `shown` keeps the last one on screen
// while the values pane slides back out, so it never goes blank mid-slide.
export default function FilterSheet({
    categories,
    total,
    noun,
    clearHref,
}: FilterSheetProps) {
    const [open, setOpen] = useState(false);
    const [drilled, setDrilled] = useState<FilterName | null>(null);
    const [shown, setShown] = useState<FilterName | null>(null);
    const [query, setQuery] = useState('');
    const drag = useDragToClose(() => setOpen(false));

    const pickedCount = categories.reduce(
        (sum, category) => sum + category.picked.length,
        0,
    );
    const current = categories.find((category) => category.name === shown);
    const results = `${total.toLocaleString('en-US')} ${total === 1 ? noun : `${noun}s`}`;

    const drillInto = (name: FilterName) => {
        setQuery('');
        setShown(name);
        setDrilled(name);
    };

    // A fresh open always starts on the category list.
    const onOpenChange = (next: boolean) => {
        setOpen(next);
        if (next) {
            setDrilled(null);
            setShown(null);
            setQuery('');
        }
    };

    return (
        <Dialog.Root open={open} onOpenChange={onOpenChange}>
            <Dialog.Trigger
                className={cn(
                    'inline-flex h-10 shrink-0 items-center gap-2 rounded-pill border px-4 text-label transition-transform duration-150 focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.97]',
                    pickedCount > 0
                        ? 'border-transparent bg-brand-soft text-on-brand-soft'
                        : 'border-line bg-surface text-ink',
                )}
            >
                <SlidersHorizontal aria-hidden="true" className="size-4" />
                Filters
                {pickedCount > 0 ? (
                    <span className="grid h-5 min-w-5 place-items-center rounded-pill bg-ink px-1.5 text-caption text-surface tabular-nums">
                        {pickedCount}
                    </span>
                ) : null}
            </Dialog.Trigger>
            <Dialog.Portal>
                <Dialog.Overlay className="fixed inset-0 z-50 bg-scrim data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0 motion-reduce:animate-none" />
                <Dialog.Content
                    ref={drag.sheetRef}
                    aria-describedby={undefined}
                    className="fixed inset-x-0 bottom-0 z-50 flex h-[86dvh] flex-col overscroll-contain rounded-t-xl bg-surface text-ink shadow-pop duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] data-[state=closed]:animate-out data-[state=closed]:slide-out-to-bottom data-[state=open]:animate-in data-[state=open]:slide-in-from-bottom motion-reduce:animate-none"
                >
                    {/* The handle and header can be dragged down to close. */}
                    <div
                        {...drag.handlers}
                        className="grid touch-none place-items-center pt-2.5 pb-1"
                    >
                        <span
                            aria-hidden="true"
                            className="h-1.5 w-10 rounded-pill bg-line"
                        />
                    </div>
                    <div
                        {...drag.handlers}
                        className="flex touch-none items-center justify-between px-5 pb-3"
                    >
                        {drilled && current ? (
                            <button
                                type="button"
                                onClick={() => setDrilled(null)}
                                className="-ml-1 inline-flex h-11 items-center gap-1 rounded-pill pr-2 text-h3 focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                            >
                                <ChevronLeft
                                    aria-hidden="true"
                                    className="size-5"
                                />
                                <span className="sr-only">
                                    Back to all filters:{' '}
                                </span>
                                {current.label}
                            </button>
                        ) : (
                            <Dialog.Title className="py-2.5 text-h3">
                                Filters
                            </Dialog.Title>
                        )}
                        {/* The title must exist for screen readers in both panes. */}
                        {drilled ? (
                            <Dialog.Title className="sr-only">
                                Filters
                            </Dialog.Title>
                        ) : null}
                        {clearHref ? (
                            <Link
                                href={clearHref}
                                preserveScroll
                                preserveState
                                className="rounded-pill py-2 text-label text-ink-muted underline underline-offset-4"
                            >
                                Clear all
                            </Link>
                        ) : null}
                    </div>

                    {/* Two panes side by side; the row slides one pane left. */}
                    <div className="relative min-h-0 flex-1 overflow-hidden border-t border-line">
                        <div
                            className={cn(
                                'absolute inset-0 flex w-[200%] transition-transform duration-300 ease-in-out motion-reduce:transition-none',
                                drilled ? '-translate-x-1/2' : 'translate-x-0',
                            )}
                            onTransitionEnd={() => {
                                if (!drilled) {
                                    setShown(null);
                                }
                            }}
                        >
                            <div
                                className="w-1/2 overflow-y-auto overscroll-contain"
                                inert={drilled !== null}
                            >
                                <CategoryList
                                    categories={categories}
                                    onPick={drillInto}
                                />
                            </div>
                            <div
                                className="w-1/2 overflow-y-auto overscroll-contain"
                                inert={drilled === null}
                            >
                                {current ? (
                                    <CategoryValues
                                        category={current}
                                        query={query}
                                        onQuery={setQuery}
                                    />
                                ) : null}
                            </div>
                        </div>
                    </div>

                    <div className="border-t border-line px-5 pt-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))]">
                        <Dialog.Close className="h-13 w-full rounded-pill bg-brand text-body font-semibold text-on-brand transition-transform duration-150 focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.98] active:bg-brand-hover">
                            Show {results}
                        </Dialog.Close>
                    </div>
                </Dialog.Content>
            </Dialog.Portal>
        </Dialog.Root>
    );
}

// ──────────────────────────────────────────────
// 3. CategoryList
// ──────────────────────────────────────────────
// A category with nothing published yet is left out, like the disabled
// pill on desktop, so the sheet never opens an empty list.
function CategoryList({
    categories,
    onPick,
}: {
    categories: SheetCategory[];
    onPick: (name: FilterName) => void;
}) {
    return (
        <ul>
            {categories
                .filter((category) =>
                    category.groups.some((group) => group.items.length > 0),
                )
                .map((category) => (
                    <li key={category.name}>
                        <button
                            type="button"
                            onClick={() => onPick(category.name)}
                            className="flex min-h-16 w-full items-center gap-3 border-b border-line px-5 text-left active:bg-surface-muted"
                        >
                            <span className="grid min-w-0 gap-0.5">
                                <span className="text-body font-semibold">
                                    {category.label}
                                </span>
                                <span
                                    className={cn(
                                        'truncate text-small',
                                        category.picked.length > 0
                                            ? 'text-on-brand-soft'
                                            : 'text-ink-muted',
                                    )}
                                >
                                    {pickedSummary(category.picked)}
                                </span>
                            </span>
                            <ChevronRight
                                aria-hidden="true"
                                className="ml-auto size-5 shrink-0 text-ink-subtle"
                            />
                        </button>
                    </li>
                ))}
        </ul>
    );
}

// ──────────────────────────────────────────────
// 4. CategoryValues
// ──────────────────────────────────────────────
// Each value is a link that adds or removes it. preserveState keeps the
// sheet open on this pane, so several values can be picked in a row.
function CategoryValues({
    category,
    query,
    onQuery,
}: {
    category: SheetCategory;
    query: string;
    onQuery: (value: string) => void;
}) {
    const itemCount = category.groups.reduce(
        (sum, group) => sum + group.items.length,
        0,
    );
    const needle = query.trim().toLowerCase();
    const groups = category.groups
        .map((group) => ({
            ...group,
            items: group.items.filter((item) =>
                item.text.toLowerCase().includes(needle),
            ),
        }))
        .filter((group) => group.items.length > 0);

    if (category.swatches) {
        return (
            <ul className="grid grid-cols-4 gap-x-3 gap-y-4 p-5">
                {category.groups.flatMap((group) =>
                    group.items.map((item) => (
                        <li key={item.key}>
                            <Link
                                href={item.href}
                                preserveScroll
                                preserveState
                                role="checkbox"
                                aria-checked={item.picked}
                                aria-label={`${item.text}, ${item.count}`}
                                className="grid justify-items-center gap-1.5 text-caption text-ink-muted"
                            >
                                <span
                                    aria-hidden="true"
                                    className={cn(
                                        'size-12 rounded-pill border border-line',
                                        item.picked &&
                                            'ring-2 ring-ink ring-offset-2 ring-offset-surface',
                                    )}
                                    style={swatchStyle(item.swatch)}
                                />
                                {item.text}
                            </Link>
                        </li>
                    )),
                )}
            </ul>
        );
    }

    return (
        <div className="pb-4">
            {itemCount >= SEARCH_FROM ? (
                <div className="px-5 pt-4 pb-2">
                    <input
                        type="search"
                        value={query}
                        onChange={(event) => onQuery(event.target.value)}
                        enterKeyHint="search"
                        aria-label={`Search ${category.label.toLowerCase()}`}
                        placeholder={`Search ${category.label.toLowerCase()}`}
                        // 16px stops iOS from zooming into the field.
                        className="h-11 w-full rounded-pill border border-line bg-surface-muted px-4 text-[16px] text-ink placeholder:text-ink-subtle focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                    />
                </div>
            ) : null}
            {groups.length === 0 ? (
                <p className="px-5 py-4 text-small text-ink-muted">
                    No match. Try another word.
                </p>
            ) : null}
            {groups.map((group, index) => (
                <div key={group.name ?? `group-${index}`}>
                    {group.name ? (
                        <p className="px-5 pt-4 pb-1 text-caption font-semibold text-ink-subtle">
                            {group.name}
                        </p>
                    ) : null}
                    {group.items.map((item) => (
                        <Link
                            key={item.key}
                            href={item.href}
                            preserveScroll
                            preserveState
                            role="checkbox"
                            aria-checked={item.picked}
                            className="flex min-h-12 items-center gap-3 px-5 text-body active:bg-surface-muted"
                        >
                            <span
                                aria-hidden="true"
                                className={cn(
                                    'grid size-5.5 shrink-0 place-items-center rounded-xs border-[1.5px]',
                                    item.picked
                                        ? 'border-ink bg-ink text-surface'
                                        : 'border-line-strong bg-surface',
                                )}
                            >
                                {item.picked ? (
                                    <Check
                                        strokeWidth={3}
                                        className="size-3.5"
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
                    ))}
                </div>
            ))}
        </div>
    );
}

// ──────────────────────────────────────────────
// 5. pickedSummary()
// ──────────────────────────────────────────────
export function pickedSummary(picked: { name: string }[]): string {
    return picked.length > 0
        ? picked.map((item) => item.name).join(', ')
        : 'Any';
}

// ──────────────────────────────────────────────
// 6. useDragToClose
// ──────────────────────────────────────────────
// The sheet follows the finger while the handle is held. A long pull
// (over 120px) or a quick flick closes it; anything else springs back.
function useDragToClose(close: () => void) {
    const sheetRef = useRef<HTMLDivElement>(null);
    const start = useRef<{ y: number; time: number; dy: number } | null>(null);

    const setOffset = (dy: number, animate: boolean) => {
        const sheet = sheetRef.current;
        if (!sheet) {
            return;
        }
        sheet.style.transition = animate
            ? 'transform 300ms cubic-bezier(0.32, 0.72, 0, 1)'
            : 'none';
        sheet.style.transform = dy > 0 ? `translateY(${dy}px)` : '';
    };

    // Letting go: a long pull or a quick flick closes the sheet.
    const release = () => {
        if (!start.current) {
            return;
        }
        const { dy, time } = start.current;
        const speed = dy / Math.max(1, performance.now() - time);
        start.current = null;
        setOffset(0, true);
        if (dy > 120 || speed > 0.5) {
            close();
        }
    };

    const handlers = {
        onPointerDown: (event: ReactPointerEvent<HTMLElement>) => {
            // Buttons and links in the header keep their own taps.
            if ((event.target as HTMLElement).closest('a, button')) {
                return;
            }
            start.current = {
                y: event.clientY,
                time: performance.now(),
                dy: 0,
            };
            event.currentTarget.setPointerCapture(event.pointerId);
        },
        onPointerMove: (event: ReactPointerEvent<HTMLElement>) => {
            if (!start.current) {
                return;
            }
            start.current.dy = Math.max(0, event.clientY - start.current.y);
            setOffset(start.current.dy, false);
        },
        onPointerUp: () => release(),
        onPointerCancel: () => release(),
    };

    return { sheetRef, handlers };
}
