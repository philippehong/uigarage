/**
 * SearchDialog
 *
 * The global search (spec 005), a Cmd K dialog like Notion or Mobbin. A
 * person types a word, picks filters of any type (website, section type,
 * page type, industry, color, style, keyword) as pills, picks a device,
 * then "Show N pages" opens /pages with all of it. The word itself can be
 * a filter too: it matches the words in the screenshot and its page copy.
 *
 * Layout: input and pills on top with the device switch and a round
 * close button, a rail of types on the left (a chip row on phones), the
 * browse view when nothing is typed, a grouped list with a preview pane
 * when typing, and a footer with key hints and the one yellow button.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types & constants - props, request state, debounce delay
 * 2. SearchDialog      - Radix dialog shell, state and keyboard
 * 3. useDebounced()    - waits for a pause in typing
 * 4. TokenPill         - one picked filter with its remove button
 * 5. DeviceSwitch      - Desktop / Tablet / Mobile, aria-pressed
 * 6. ScopeRail         - Everything plus one entry per type
 * 7. BrowseView        - site tiles, industry cards, pill groups
 * 8. SuggestList       - the grouped listbox with keyboard focus
 * 9. PreviewPane       - first three matching pages
 * 10. Footer           - key hints and "Show N pages"
 * ---------------------------------------------------------
 *
 * Dependencies: @radix-ui/react-dialog (directly, because ui/dialog adds
 * its own close button), lucide-react, global-search/search-api
 * Used by: global-search/search-provider.tsx
 */

import * as DialogPrimitive from '@radix-ui/react-dialog';
import { router } from '@inertiajs/react';
import { RotateCw, Search, X } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { KeyboardEvent, ReactNode, RefObject } from 'react';
import SiteIcon from '@/components/public/site-icon';
import { cn } from '@/lib/utils';
import type { Device, FilterOption } from '@/types/public';
import FilterIcon, { DEVICES, SEARCH_TYPES, typeLabel } from './filter-icon';
import type { SearchType } from './filter-icon';
import {
    addToken,
    fetchPreview,
    fetchSuggest,
    removeToken,
    resultsHref,
} from './search-api';
import type {
    BrowseView as BrowseData,
    PreviewResponse,
    SearchToken,
    SuggestGroup,
    SuggestItem,
} from './search-api';

// ──────────────────────────────────────────────
// 1. Types & constants
// ──────────────────────────────────────────────
type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    // What the dialog starts with each time it opens: the filters of the
    // /pages list behind it, or nothing elsewhere.
    initialTokens: SearchToken[];
    device: Device | null;
    onDeviceChange: (device: Device | null) => void;
};

type Remote<T> =
    | { status: 'loading'; data: T | null }
    | { status: 'ready'; data: T }
    | { status: 'error'; data: T | null };

type Scope = SearchType | 'all';

// Long enough to skip most keystrokes of a fast typist, short enough to
// feel instant.
const DEBOUNCE_MS = 150;

// ──────────────────────────────────────────────
// 2. SearchDialog
// ──────────────────────────────────────────────
export default function SearchDialog({
    open,
    onOpenChange,
    initialTokens,
    device,
    onDeviceChange,
}: Props) {
    const [tokens, setTokens] = useState<SearchToken[]>(initialTokens);
    const [term, setTerm] = useState('');
    const [scope, setScope] = useState<Scope>('all');
    const [active, setActive] = useState(0);
    const [retry, setRetry] = useState(0);
    const [suggest, setSuggest] = useState<
        Remote<{ groups: SuggestGroup[]; browse: BrowseData | null }>
    >({ status: 'loading', data: null });
    const [preview, setPreview] = useState<Remote<PreviewResponse>>({
        status: 'loading',
        data: null,
    });
    const input = useRef<HTMLInputElement>(null);
    const debouncedTerm = useDebounced(term, DEBOUNCE_MS);

    // Each opening starts from the page behind the dialog. Laravel
    // comparison: like old() input, the form refills from the request.
    useEffect(() => {
        if (open) {
            setTokens(initialTokens);
            setTerm('');
            setScope('all');
            setActive(0);
        }
        // initialTokens is rebuilt on every render of the provider; only
        // the moment of opening matters here.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    // ── Suggestions ─────────────────────────────
    // A newer request aborts the older one, so a slow answer for "pri"
    // never overwrites the answer for "pricing".
    useEffect(() => {
        if (!open) {
            return;
        }

        const controller = new AbortController();
        setSuggest((current) => ({ status: 'loading', data: current.data }));
        fetchSuggest(
            tokens,
            device,
            debouncedTerm,
            scope === 'all' ? null : scope,
            controller.signal,
        )
            .then((data) => {
                setSuggest({ status: 'ready', data });
                setActive(0);
            })
            .catch(() => {
                if (!controller.signal.aborted) {
                    setSuggest((current) => ({
                        status: 'error',
                        data: current.data,
                    }));
                }
            });

        return () => controller.abort();
    }, [open, tokens, device, debouncedTerm, scope, retry]);

    // The list as one flat array, so Up and Down cross group borders.
    const groups = suggest.data?.groups ?? [];
    const flat = useMemo(
        () => groups.flatMap((group) => group.items),
        [groups],
    );
    const browse =
        term.trim() === '' && scope === 'all' ? suggest.data?.browse : null;
    const highlighted = browse ? null : (flat[active] ?? null);

    // ── Preview ─────────────────────────────────
    // Shows what picking the highlighted row would give, like Notion's
    // peek. With nothing highlighted it shows the current result.
    const previewTokens = useMemo(
        () =>
            highlighted
                ? addToken(tokens, {
                      type: highlighted.type,
                      value: highlighted.value,
                      label: highlighted.label,
                  })
                : tokens,
        [tokens, highlighted],
    );
    const debouncedPreview = useDebounced(previewTokens, DEBOUNCE_MS);
    const baseTotal = useBaseTotal(open, tokens, device, retry);

    useEffect(() => {
        if (!open) {
            return;
        }

        const controller = new AbortController();
        setPreview((current) => ({ status: 'loading', data: current.data }));
        fetchPreview(debouncedPreview, device, controller.signal)
            .then((data) => setPreview({ status: 'ready', data }))
            .catch(() => {
                if (!controller.signal.aborted) {
                    setPreview((current) => ({
                        status: 'error',
                        data: current.data,
                    }));
                }
            });

        return () => controller.abort();
    }, [open, debouncedPreview, device, retry]);

    // ── Actions ─────────────────────────────────
    const focusInput = () => input.current?.focus();

    const pick = (token: SearchToken) => {
        setTokens((current) => addToken(current, token));
        setTerm('');
        setScope('all');
        setActive(0);
        focusInput();
    };

    const unpick = (token: SearchToken) => {
        setTokens((current) => removeToken(current, token));
        focusInput();
    };

    const showResults = () => {
        // A word still in the field counts, so typing "pricing" and
        // pressing the button searches for it.
        const word = term.trim();
        const final = word
            ? addToken(tokens, { type: 'text', value: word, label: word })
            : tokens;

        onOpenChange(false);
        router.visit(resultsHref(final, device));
    };

    // ── Keyboard ────────────────────────────────
    // Up and Down move through the list, Enter picks the row (or shows
    // results when there is no list), Cmd or Ctrl Enter always shows
    // results, Backspace in an empty field removes the last pill. Esc is
    // handled by Radix, which also returns focus to the trigger.
    const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'ArrowDown' && flat.length > 0 && !browse) {
            event.preventDefault();
            setActive((index) => (index + 1) % flat.length);
        } else if (event.key === 'ArrowUp' && flat.length > 0 && !browse) {
            event.preventDefault();
            setActive((index) => (index - 1 + flat.length) % flat.length);
        } else if (event.key === 'Enter') {
            event.preventDefault();

            if (event.metaKey || event.ctrlKey || browse || !highlighted) {
                showResults();
            } else {
                pick(highlighted);
            }
        } else if (
            event.key === 'Backspace' &&
            term === '' &&
            tokens.length > 0
        ) {
            setTokens((current) => current.slice(0, -1));
        }
    };

    const total = baseTotal ?? 0;
    const optionId = (index: number) => `global-search-option-${index}`;

    return (
        <DialogPrimitive.Root open={open} onOpenChange={onOpenChange}>
            <DialogPrimitive.Portal>
                <DialogPrimitive.Overlay className="fixed inset-0 z-50 bg-scrim data-[state=closed]:animate-out data-[state=closed]:duration-150 data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:duration-200 data-[state=open]:fade-in-0" />
                <DialogPrimitive.Content
                    aria-describedby={undefined}
                    onOpenAutoFocus={(event) => {
                        event.preventDefault();
                        focusInput();
                    }}
                    className={cn(
                        'fixed inset-0 z-50 flex flex-col overflow-hidden bg-surface text-ink shadow-pop',
                        'sm:inset-auto sm:top-14 sm:left-1/2 sm:h-[min(720px,calc(100dvh-112px))] sm:w-[min(1080px,calc(100%-32px))] sm:-translate-x-1/2 sm:rounded-xl',
                        'ease-(--ease-out) data-[state=closed]:animate-out data-[state=closed]:duration-150 data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:duration-200 data-[state=open]:fade-in-0 data-[state=open]:zoom-in-97',
                    )}
                >
                    <DialogPrimitive.Title className="sr-only">
                        Search
                    </DialogPrimitive.Title>

                    {/* Top row: search field with pills, device, close */}
                    <form
                        role="search"
                        onSubmit={(event) => {
                            event.preventDefault();
                            showResults();
                        }}
                        className="flex flex-wrap items-center gap-2 px-4 pt-4 pb-3 sm:pl-6"
                    >
                        <Search
                            aria-hidden="true"
                            strokeWidth={1.75}
                            className="size-5 shrink-0 text-ink-muted"
                        />
                        {tokens.map((token) => (
                            <TokenPill
                                key={`${token.type}-${token.value}`}
                                token={token}
                                onRemove={() => unpick(token)}
                            />
                        ))}
                        <label
                            htmlFor="global-search-input"
                            className="sr-only"
                        >
                            Search screenshots and filters
                        </label>
                        <input
                            ref={input}
                            id="global-search-input"
                            type="search"
                            autoComplete="off"
                            spellCheck={false}
                            role="combobox"
                            aria-expanded={!browse}
                            aria-controls="global-search-list"
                            aria-activedescendant={
                                highlighted ? optionId(active) : undefined
                            }
                            value={term}
                            maxLength={100}
                            onChange={(event) => {
                                setTerm(event.target.value);
                                setActive(0);
                            }}
                            onKeyDown={onKeyDown}
                            placeholder={
                                scope === 'all'
                                    ? 'Search words, sites, sections, colors'
                                    : `Search ${SEARCH_TYPES.find((item) => item.key === scope)?.plural.toLowerCase()}`
                            }
                            className="h-10 min-w-40 flex-1 bg-transparent text-body-l text-ink placeholder:text-ink-subtle focus:outline-none [&::-webkit-search-cancel-button]:hidden"
                        />
                        {/* On phones the device switch drops to its own row,
                            so the close button stays at the top right. */}
                        <DeviceSwitch
                            device={device}
                            onChange={onDeviceChange}
                            className="order-last sm:order-none"
                        />
                        <DialogPrimitive.Close
                            aria-label="Close search"
                            className="inline-flex size-10 shrink-0 items-center justify-center rounded-pill bg-surface-muted text-ink-muted hover:bg-surface-sunken hover:text-ink"
                        >
                            <X
                                aria-hidden="true"
                                strokeWidth={1.75}
                                className="size-5"
                            />
                        </DialogPrimitive.Close>
                    </form>

                    {/* Body: rail, then browse view or list with preview */}
                    <div className="flex min-h-0 flex-1 flex-col border-t border-line sm:flex-row">
                        <ScopeRail
                            scope={scope}
                            onPick={(next) => {
                                setScope(next);
                                setActive(0);
                                focusInput();
                            }}
                        />
                        {suggest.status === 'error' && !suggest.data ? (
                            <ErrorState
                                onRetry={() => setRetry((n) => n + 1)}
                            />
                        ) : browse ? (
                            <BrowseView data={browse} onPick={pick} />
                        ) : (
                            <>
                                <SuggestList
                                    groups={groups}
                                    active={active}
                                    loading={
                                        suggest.status === 'loading' &&
                                        !suggest.data
                                    }
                                    failed={suggest.status === 'error'}
                                    term={term.trim()}
                                    optionId={optionId}
                                    onHover={setActive}
                                    onPick={pick}
                                    onRetry={() => setRetry((n) => n + 1)}
                                />
                                <PreviewPane
                                    preview={preview}
                                    label={
                                        highlighted
                                            ? highlighted.type === 'text'
                                                ? `Says: ${highlighted.label}`
                                                : `With ${highlighted.label}`
                                            : 'Current results'
                                    }
                                />
                            </>
                        )}
                    </div>

                    <Footer
                        total={total}
                        loading={baseTotal === null}
                        onShow={showResults}
                    />
                </DialogPrimitive.Content>
            </DialogPrimitive.Portal>
        </DialogPrimitive.Root>
    );
}

// ──────────────────────────────────────────────
// 3. useDebounced()
// ──────────────────────────────────────────────
// Returns the value once it has stopped changing for `delay` ms. Like a
// queued job with a delay that restarts on every new dispatch.
export function useDebounced<T>(value: T, delay: number): T {
    const [settled, setSettled] = useState(value);

    useEffect(() => {
        const timer = window.setTimeout(() => setSettled(value), delay);

        return () => window.clearTimeout(timer);
    }, [value, delay]);

    return settled;
}

// The count on the yellow button: the picked filters only, never the
// highlighted row, so the number does not jump while moving the cursor.
function useBaseTotal(
    open: boolean,
    tokens: SearchToken[],
    device: Device | null,
    retry: number,
): number | null {
    const [total, setTotal] = useState<number | null>(null);

    useEffect(() => {
        if (!open) {
            return;
        }

        const controller = new AbortController();
        fetchPreview(tokens, device, controller.signal)
            .then((data) => setTotal(data.total))
            .catch(() => {
                // The preview pane shows the error; the button keeps the
                // last known number.
            });

        return () => controller.abort();
    }, [open, tokens, device, retry]);

    return total;
}

// ──────────────────────────────────────────────
// 4. TokenPill
// ──────────────────────────────────────────────
function TokenPill({
    token,
    onRemove,
}: {
    token: SearchToken;
    onRemove: () => void;
}) {
    const text = token.type === 'text' ? `Says: ${token.label}` : token.label;

    return (
        <span
            data-token={token.type}
            className="inline-flex h-9 max-w-full items-center gap-1.5 rounded-pill bg-brand-soft pr-1 pl-3 text-label text-on-brand-soft"
        >
            <FilterIcon type={token.type} swatch={token.swatch} size={14} />
            <span className="truncate">{text}</span>
            <button
                type="button"
                onClick={onRemove}
                aria-label={`Remove ${typeLabel(token.type)} ${token.label}`}
                className="inline-flex size-7 items-center justify-center rounded-pill hover:bg-brand/30"
            >
                <X aria-hidden="true" className="size-3.5" />
            </button>
        </span>
    );
}

// ──────────────────────────────────────────────
// 5. DeviceSwitch
// ──────────────────────────────────────────────
// Toggle buttons, not radios: pressing the picked device again clears it
// and pages go back to their default screenshot.
function DeviceSwitch({
    device,
    onChange,
    className,
}: {
    device: Device | null;
    onChange: (device: Device | null) => void;
    className?: string;
}) {
    return (
        <div
            role="group"
            aria-label="Device"
            className={cn(
                'inline-flex shrink-0 gap-0.5 rounded-pill bg-surface-muted p-1',
                className,
            )}
        >
            {DEVICES.map((item) => {
                const Icon = item.icon;
                const pressed = device === item.key;

                return (
                    <button
                        key={item.key}
                        type="button"
                        aria-pressed={pressed}
                        aria-label={item.label}
                        title={item.label}
                        onClick={() => onChange(pressed ? null : item.key)}
                        className={cn(
                            'inline-flex size-9 items-center justify-center rounded-pill',
                            pressed
                                ? 'bg-surface text-ink shadow-rest'
                                : 'text-ink-muted hover:text-ink',
                        )}
                    >
                        <Icon
                            aria-hidden="true"
                            strokeWidth={1.75}
                            className="size-4.5"
                        />
                    </button>
                );
            })}
        </div>
    );
}

// ──────────────────────────────────────────────
// 6. ScopeRail
// ──────────────────────────────────────────────
// A side rail on wider screens, a scrolling chip row on phones. Picking
// a type lists all its values, even with nothing typed.
function ScopeRail({
    scope,
    onPick,
}: {
    scope: Scope;
    onPick: (scope: Scope) => void;
}) {
    const entries: { key: Scope; label: string }[] = [
        { key: 'all', label: 'Everything' },
        ...SEARCH_TYPES.map((item) => ({ key: item.key, label: item.plural })),
    ];

    return (
        <nav
            aria-label="Search in"
            className="flex shrink-0 gap-1 overflow-x-auto border-b border-line px-3 py-2 sm:w-58 sm:flex-col sm:gap-0.5 sm:overflow-y-auto sm:border-r sm:border-b-0 sm:p-3"
        >
            {entries.map((entry) => {
                const current = scope === entry.key;

                return (
                    <button
                        key={entry.key}
                        type="button"
                        aria-current={current ? 'true' : undefined}
                        onClick={() => onPick(entry.key)}
                        className={cn(
                            'inline-flex h-10 shrink-0 items-center gap-3 rounded-pill px-3 text-label whitespace-nowrap sm:h-11',
                            current
                                ? 'bg-surface-muted text-ink'
                                : 'text-ink-muted hover:bg-surface-muted hover:text-ink',
                        )}
                    >
                        <FilterIcon type={entry.key} size={18} />
                        {entry.label}
                    </button>
                );
            })}
        </nav>
    );
}

// ──────────────────────────────────────────────
// 7. BrowseView
// ──────────────────────────────────────────────
// What shows before typing: something to click right away. Every count
// already respects the picked pills, and values with no result are gone.
function BrowseView({
    data,
    onPick,
}: {
    data: BrowseData;
    onPick: (token: SearchToken) => void;
}) {
    const empty =
        data.websites.length === 0 &&
        data.industries.length === 0 &&
        data.pills.length === 0;

    if (empty) {
        return (
            <div className="flex-1 p-6 text-body text-ink-muted">
                Nothing more to narrow down. Show the pages, or remove a filter.
            </div>
        );
    }

    return (
        <div className="grid min-w-0 flex-1 content-start gap-6 overflow-y-auto px-4 pt-5 pb-6 sm:px-6">
            {data.websites.length > 0 ? (
                <BrowseSection type="site" title="Websites">
                    <div className="flex flex-wrap gap-3">
                        {data.websites.map((site) => (
                            <button
                                key={site.slug}
                                type="button"
                                aria-label={`${site.name}, ${site.count} pages`}
                                title={site.name}
                                onClick={() =>
                                    onPick({
                                        type: 'site',
                                        value: site.slug,
                                        label: site.name,
                                    })
                                }
                                className="rounded-lg transition-transform duration-150 ease-(--ease-out) hover:-translate-y-0.5"
                            >
                                <SiteIcon
                                    name={site.name}
                                    icon={site.icon}
                                    size="lg"
                                />
                            </button>
                        ))}
                    </div>
                </BrowseSection>
            ) : null}
            {data.industries.length > 0 ? (
                <BrowseSection type="industry" title="Industries">
                    <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                        {data.industries.map((industry) => (
                            <button
                                key={industry.slug}
                                type="button"
                                onClick={() =>
                                    onPick({
                                        type: 'industry',
                                        value: industry.slug,
                                        label: industry.name,
                                    })
                                }
                                className="grid gap-1 rounded-lg bg-surface-muted p-4 text-left hover:bg-surface-sunken"
                            >
                                <span className="text-label text-ink">
                                    {industry.name}
                                </span>
                                <span className="text-caption text-ink-subtle tabular-nums">
                                    {pagesLabel(industry.count)}
                                </span>
                            </button>
                        ))}
                    </div>
                </BrowseSection>
            ) : null}
            {data.pills.map((group) => (
                <BrowseSection
                    key={group.key}
                    type={group.key}
                    title={group.title}
                >
                    <div className="flex flex-wrap gap-2">
                        {group.items.map((item) => (
                            <PillButton
                                key={item.slug}
                                type={group.key}
                                option={item}
                                onPick={onPick}
                            />
                        ))}
                    </div>
                </BrowseSection>
            ))}
        </div>
    );
}

function BrowseSection({
    type,
    title,
    children,
}: {
    type: SearchType;
    title: string;
    children: ReactNode;
}) {
    return (
        <section className="grid gap-3">
            <h2 className="flex items-center gap-2 text-caption text-ink-subtle">
                <FilterIcon type={type} size={14} />
                {title}
            </h2>
            {children}
        </section>
    );
}

function PillButton({
    type,
    option,
    onPick,
}: {
    type: SearchType;
    option: FilterOption;
    onPick: (token: SearchToken) => void;
}) {
    return (
        <button
            type="button"
            onClick={() =>
                onPick({
                    type,
                    value: option.slug,
                    label: option.name,
                    swatch: option.swatch ?? null,
                })
            }
            className="inline-flex h-10 items-center gap-2 rounded-pill bg-surface-muted px-4 text-label text-ink hover:bg-surface-sunken"
        >
            {type === 'color' ? (
                <FilterIcon type="color" swatch={option.swatch} size={16} />
            ) : null}
            {option.name}
        </button>
    );
}

// ──────────────────────────────────────────────
// 8. SuggestList
// ──────────────────────────────────────────────
// A listbox driven from the input (aria-activedescendant), so focus
// stays in the field while Up and Down move the highlight. The matched
// part of each name is bold.
function SuggestList({
    groups,
    active,
    loading,
    failed,
    term,
    optionId,
    onHover,
    onPick,
    onRetry,
}: {
    groups: SuggestGroup[];
    active: number;
    loading: boolean;
    failed: boolean;
    term: string;
    optionId: (index: number) => string;
    onHover: (index: number) => void;
    onPick: (token: SearchToken) => void;
    onRetry: () => void;
}) {
    const list = useRef<HTMLDivElement>(null);
    let index = -1;

    useScrollIntoView(list, optionId(active));

    if (loading) {
        return (
            <div
                className="grid flex-1 content-start gap-2 p-4"
                aria-hidden="true"
            >
                {[0, 1, 2, 3, 4].map((row) => (
                    <div
                        key={row}
                        className="h-12 animate-pulse rounded-pill bg-surface-sunken"
                    />
                ))}
            </div>
        );
    }

    return (
        <div
            ref={list}
            id="global-search-list"
            role="listbox"
            aria-label="Suggestions"
            className="min-w-0 flex-1 overflow-y-auto px-3 py-2"
        >
            {failed ? (
                <p className="flex items-center gap-2 px-3 py-2 text-small text-ink-muted">
                    The list did not update.
                    <button
                        type="button"
                        onClick={onRetry}
                        className="text-ink underline underline-offset-4"
                    >
                        Try again
                    </button>
                </p>
            ) : null}
            {groups.map((group) => (
                <div key={group.key} role="group" aria-label={group.title}>
                    <div className="flex items-center gap-2 px-3 pt-3 pb-1 text-caption text-ink-subtle">
                        <FilterIcon type={group.key} size={14} />
                        {group.title}
                    </div>
                    {group.items.map((item) => {
                        index += 1;
                        const position = index;
                        const selected = position === active;

                        return (
                            <div
                                key={`${item.type}-${item.value}`}
                                id={optionId(position)}
                                role="option"
                                aria-selected={selected}
                                onMouseMove={() => {
                                    if (!selected) {
                                        onHover(position);
                                    }
                                }}
                                onClick={() => onPick(asToken(item))}
                                className={cn(
                                    'flex min-h-12 cursor-pointer items-center gap-3 rounded-pill px-3 py-1.5',
                                    selected
                                        ? 'bg-brand-soft text-on-brand-soft'
                                        : 'text-ink',
                                )}
                            >
                                <span className="inline-flex size-8 shrink-0 items-center justify-center rounded-pill bg-surface-muted text-ink">
                                    <FilterIcon
                                        type={item.type}
                                        swatch={item.swatch}
                                        size={item.type === 'color' ? 18 : 16}
                                    />
                                </span>
                                <span className="grid min-w-0 flex-1">
                                    <span className="truncate text-body">
                                        {item.type === 'text' ? (
                                            <>
                                                Screenshots that say{' '}
                                                <strong className="font-bold">
                                                    {item.label}
                                                </strong>
                                            </>
                                        ) : (
                                            <Highlight
                                                text={item.label}
                                                term={term}
                                            />
                                        )}
                                    </span>
                                    {item.sub ? (
                                        <span className="truncate text-caption text-ink-subtle">
                                            {item.sub}
                                        </span>
                                    ) : null}
                                </span>
                                <span className="shrink-0 text-caption text-ink-subtle tabular-nums">
                                    {pagesLabel(item.count)}
                                </span>
                            </div>
                        );
                    })}
                </div>
            ))}
            {groups.length === 0 && !failed ? (
                <p className="px-3 py-4 text-body text-ink-muted">
                    {term
                        ? 'No filter matches that word. Press Enter to search the words in screenshots.'
                        : 'Nothing here for these filters.'}
                </p>
            ) : null}
        </div>
    );
}

function asToken(item: SuggestItem): SearchToken {
    return {
        type: item.type,
        value: item.value,
        label: item.label,
        swatch: item.swatch,
    };
}

// Bold the first match of the typed word, case-insensitive.
function Highlight({ text, term }: { text: string; term: string }) {
    const at = term ? text.toLowerCase().indexOf(term.toLowerCase()) : -1;

    if (at === -1) {
        return <>{text}</>;
    }

    return (
        <>
            {text.slice(0, at)}
            <strong className="font-bold">
                {text.slice(at, at + term.length)}
            </strong>
            {text.slice(at + term.length)}
        </>
    );
}

// Keeps the highlighted row visible while arrowing through a long list.
function useScrollIntoView(
    container: RefObject<HTMLElement | null>,
    id: string,
) {
    useEffect(() => {
        const row = container.current?.querySelector(`#${id}`);

        if (row && 'scrollIntoView' in row) {
            (row as HTMLElement).scrollIntoView({ block: 'nearest' });
        }
    }, [container, id]);
}

// ──────────────────────────────────────────────
// 9. PreviewPane
// ──────────────────────────────────────────────
// Hidden on narrow screens, where the list needs the room.
function PreviewPane({
    preview,
    label,
}: {
    preview: Remote<PreviewResponse>;
    label: string;
}) {
    const items = preview.data?.items ?? [];

    return (
        <aside
            aria-label="Preview"
            className="m-3 hidden w-75 shrink-0 flex-col gap-3 overflow-y-auto rounded-lg bg-surface-muted p-4 lg:flex"
        >
            <div className="flex items-center gap-2 text-caption text-ink-subtle">
                <span className="truncate">{label}</span>
                {preview.data ? (
                    <span className="ml-auto tabular-nums">
                        {pagesLabel(preview.data.total)}
                    </span>
                ) : null}
            </div>
            {preview.status === 'error' ? (
                <p className="text-small text-ink-muted">
                    The preview did not load.
                </p>
            ) : null}
            {!preview.data && preview.status === 'loading'
                ? [0, 1, 2].map((row) => (
                      <div
                          key={row}
                          className="aspect-[4/3] animate-pulse rounded-md bg-surface-sunken"
                          aria-hidden="true"
                      />
                  ))
                : null}
            {items.map((page) => (
                <div key={page.id} className="grid gap-1.5">
                    <div className="aspect-[4/3] overflow-hidden rounded-md bg-surface-sunken">
                        {page.image ? (
                            <img
                                src={page.image.src}
                                width={page.image.width}
                                height={page.image.height}
                                alt=""
                                loading="lazy"
                                className="size-full object-cover object-top"
                            />
                        ) : null}
                    </div>
                    <span className="truncate text-small">
                        <span className="font-semibold">{page.title}</span>{' '}
                        <span className="text-ink-muted">
                            {page.website.name}
                        </span>
                    </span>
                    {page.match?.snippet ? (
                        <p className="line-clamp-2 text-small text-ink-muted">
                            {page.match.snippet}
                        </p>
                    ) : null}
                </div>
            ))}
            {preview.data && items.length === 0 ? (
                <p className="text-small text-ink-muted">
                    No pages yet for this mix.
                </p>
            ) : null}
        </aside>
    );
}

function ErrorState({ onRetry }: { onRetry: () => void }) {
    return (
        <div className="grid flex-1 content-start justify-items-start gap-3 p-6">
            <p className="text-body">
                Search did not load. Check your connection and try again.
            </p>
            <button
                type="button"
                onClick={onRetry}
                className="inline-flex h-10 items-center gap-2 rounded-pill border border-line-strong px-4 text-label hover:bg-surface-muted"
            >
                <RotateCw aria-hidden="true" className="size-4" />
                Try again
            </button>
        </div>
    );
}

// ──────────────────────────────────────────────
// 10. Footer
// ──────────────────────────────────────────────
// The only filled button in the dialog (DESIGN.md: one primary per view).
// Key hints are for keyboards, so phones skip them.
function Footer({
    total,
    loading,
    onShow,
}: {
    total: number;
    loading: boolean;
    onShow: () => void;
}) {
    return (
        <div className="flex items-center gap-4 border-t border-line px-4 py-3 text-caption text-ink-subtle sm:pl-6">
            <span className="hidden items-center gap-4 md:flex">
                <KeyHint keys="Up Down" action="move" />
                <KeyHint keys="Enter" action="add filter" />
                <KeyHint keys="Backspace" action="remove last" />
            </span>
            <span className="flex-1" />
            <button
                type="button"
                onClick={onShow}
                aria-live="polite"
                className="inline-flex h-11 w-full items-center justify-center rounded-pill bg-brand px-5 text-label text-on-brand hover:bg-brand-hover active:scale-[0.97] sm:w-auto"
            >
                {loading ? 'Show pages' : `Show ${pagesLabel(total)}`}
            </button>
        </div>
    );
}

function KeyHint({ keys, action }: { keys: string; action: string }) {
    return (
        <span>
            <kbd className="rounded-xs bg-surface-muted px-1.5 py-0.5 font-sans font-semibold">
                {keys}
            </kbd>{' '}
            {action}
        </span>
    );
}

function pagesLabel(count: number): string {
    return `${count.toLocaleString('en-US')} ${count === 1 ? 'page' : 'pages'}`;
}
