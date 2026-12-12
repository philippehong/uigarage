/**
 * GlobalSearchProvider
 *
 * Owns the one global search dialog (spec 005) for the public layout:
 * whether it is open, the device the person picked, and the hotkeys.
 * Any SearchTrigger inside it opens the dialog. The layout is persistent
 * in Inertia, so the device choice survives page visits.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Context              - open() for triggers; useOptionalGlobalSearch()
 *                           for parts that may render outside it
 * 2. GlobalSearchProvider - state, hotkeys, the dialog
 * 3. useStoredDevice()    - device from the URL, else localStorage
 * 4. SearchTrigger        - the search pill in the top bar and the hero
 * ---------------------------------------------------------
 *
 * Dependencies: global-search/search-dialog, global-search/search-api
 * Used by: layouts/public-layout.tsx, pages/home.tsx
 */

import { usePage } from '@inertiajs/react';
import { Search } from 'lucide-react';
import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useMemo,
    useState,
} from 'react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import type { BrowseFilters, Device } from '@/types/public';
import { tokensFromProps } from './search-api';
import SearchDialog from './search-dialog';

// ──────────────────────────────────────────────
// 1. Context
// ──────────────────────────────────────────────
type GlobalSearchContext = { open: () => void };

const Context = createContext<GlobalSearchContext | null>(null);

export function useGlobalSearch(): GlobalSearchContext {
    const value = useContext(Context);

    if (!value) {
        throw new Error(
            'useGlobalSearch must be used inside GlobalSearchProvider',
        );
    }

    return value;
}

// For parts that may render outside the provider (unit tests, a page
// without the public layout): null instead of an error, so the caller
// can leave its search button out.
export function useOptionalGlobalSearch(): GlobalSearchContext | null {
    return useContext(Context);
}

const DEVICE_KEY = 'uigarage.search.device';
const DEVICE_VALUES: Device[] = ['desktop', 'tablet', 'mobile'];

type PageProps = {
    filters?: Partial<BrowseFilters>;
    search?: string | null;
    device?: Device | null;
};

// ──────────────────────────────────────────────
// 2. GlobalSearchProvider
// ──────────────────────────────────────────────
// Cmd K or Ctrl K opens it from anywhere, like Notion and Linear. "/"
// opens it too, unless the person is typing in another field.
export default function GlobalSearchProvider({
    children,
}: {
    children: ReactNode;
}) {
    const { url, props } = usePage<PageProps>();
    const [isOpen, setOpen] = useState(false);
    const onPages = /^\/pages(\/|\?|$)/.test(url);
    const [device, setDevice] = useStoredDevice(
        onPages ? (props.device ?? null) : undefined,
    );

    // On /pages the dialog edits the list's own search. Elsewhere it
    // starts empty.
    const initialTokens = useMemo(
        () =>
            onPages
                ? tokensFromProps(
                      props.filters?.active,
                      props.search,
                      props.filters?.options?.colors,
                  )
                : [],
        [onPages, props.filters, props.search],
    );

    const open = useCallback(() => setOpen(true), []);

    useEffect(() => {
        const onKey = (event: KeyboardEvent) => {
            const target = event.target as HTMLElement | null;
            const typing =
                target?.isContentEditable ||
                ['INPUT', 'TEXTAREA', 'SELECT'].includes(target?.tagName ?? '');

            if (
                (event.metaKey || event.ctrlKey) &&
                event.key.toLowerCase() === 'k'
            ) {
                event.preventDefault();
                setOpen((current) => !current);
            } else if (
                event.key === '/' &&
                !typing &&
                !event.metaKey &&
                !event.ctrlKey
            ) {
                event.preventDefault();
                setOpen(true);
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, []);

    const value = useMemo(() => ({ open }), [open]);

    return (
        <Context.Provider value={value}>
            {children}
            <SearchDialog
                open={isOpen}
                onOpenChange={setOpen}
                initialTokens={initialTokens}
                device={device}
                onDeviceChange={setDevice}
            />
        </Context.Provider>
    );
}

// ──────────────────────────────────────────────
// 3. useStoredDevice()
// ──────────────────────────────────────────────
// The URL wins on /pages (a shared link shows what it says). Otherwise
// the last device this browser picked, read after mount so the server
// render and the first client render match.
function useStoredDevice(
    fromUrl: Device | null | undefined,
): [Device | null, (device: Device | null) => void] {
    const [device, setDevice] = useState<Device | null>(fromUrl ?? null);

    useEffect(() => {
        if (fromUrl !== undefined) {
            setDevice(fromUrl);

            return;
        }

        try {
            const stored = window.localStorage.getItem(DEVICE_KEY);
            setDevice(
                DEVICE_VALUES.includes(stored as Device)
                    ? (stored as Device)
                    : null,
            );
        } catch {
            // Storage can be blocked (private mode). The default is fine.
        }
    }, [fromUrl]);

    const update = useCallback((next: Device | null) => {
        setDevice(next);

        try {
            if (next) {
                window.localStorage.setItem(DEVICE_KEY, next);
            } else {
                window.localStorage.removeItem(DEVICE_KEY);
            }
        } catch {
            // Same as above: the choice still holds for this visit.
        }
    }, []);

    return [device, update];
}

// ──────────────────────────────────────────────
// 4. SearchTrigger
// ──────────────────────────────────────────────
// Looks like a search field so people know what it does, but it is a
// button that opens the dialog. The kbd hint shows the shortcut.
export function SearchTrigger({
    size = 'nav',
    className,
}: {
    size?: 'nav' | 'hero';
    className?: string;
}) {
    const { open } = useGlobalSearch();
    const hero = size === 'hero';

    return (
        <button
            type="button"
            onClick={open}
            aria-haspopup="dialog"
            data-search-trigger={size}
            className={cn(
                'flex w-full items-center gap-2 rounded-pill border border-line text-left text-ink-subtle hover:border-line-strong',
                hero
                    ? 'h-17 bg-surface pr-2 pl-5 text-body-l shadow-rest'
                    : 'h-10 bg-surface-muted pr-2 pl-3.5 text-label',
                className,
            )}
        >
            <Search
                aria-hidden="true"
                strokeWidth={1.75}
                className={cn(
                    'shrink-0 text-ink-muted',
                    hero ? 'size-5' : 'size-4',
                )}
            />
            <span className="min-w-0 flex-1 truncate">
                {hero ? 'Search words, sites, sections, colors' : 'Search'}
            </span>
            <kbd
                aria-hidden="true"
                className={cn(
                    'hidden rounded-xs px-2 py-0.5 font-sans text-caption text-ink-muted sm:inline',
                    hero ? 'bg-surface-muted' : 'bg-surface',
                )}
            >
                Cmd K
            </kbd>
            {hero ? (
                <span className="inline-flex h-13 shrink-0 items-center rounded-pill bg-brand px-7 text-label text-on-brand">
                    Search
                </span>
            ) : null}
        </button>
    );
}
