/**
 * MatchStrip
 *
 * The sticky strip on the page view after arriving from a filtered list
 * (2026-12-12 audit): what the list was filtered by ("Says: pricing"),
 * "Section 2 of 3", up and down to step through the matching sections,
 * and the way back to the results. Without it, a person who searched for
 * a word landed on a screenshot with no sign of where the word was.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types          - props
 * 2. useMatchSteps  - which match is current; next and previous; j and k
 * 3. MatchStrip     - the strip
 * ---------------------------------------------------------
 *
 * Dependencies: lucide-react, Inertia Link, filter-bar SaysPill look
 * Data source: `matches` prop from App\Http\Controllers\PublicSite\PageController
 * Used by: pages/sites/page.tsx
 */

import { Link } from '@inertiajs/react';
import { ChevronDown, ChevronUp, ScanText, X } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { cn } from '@/lib/utils';
import type { PageMatches } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
type MatchStripProps = {
    matches: PageMatches;
    // The matching slugs shown on the current device, top to bottom.
    slugs: string[];
    current: number;
    onStep: (index: number) => void;
    // The page without the filters, for the remove button.
    plainUrl: string;
};

// ──────────────────────────────────────────────
// 2. useMatchSteps
// ──────────────────────────────────────────────
// Starts on the section in the URL hash (the card linked to the first
// match), else the first match. Stepping sets the hash, so the page's
// own anchor code scrolls there and the address can be shared. j and k
// step too, unless the person is typing.
export function useMatchSteps(slugs: string[]): {
    current: number;
    step: (index: number) => void;
} {
    const [current, setCurrent] = useState(0);
    const key = slugs.join('|');

    useEffect(() => {
        const hash = decodeURIComponent(window.location.hash.slice(1));
        const index = key.split('|').indexOf(hash);
        setCurrent(index >= 0 ? index : 0);
    }, [key]);

    const step = useCallback(
        (index: number) => {
            if (slugs.length === 0) {
                return;
            }

            const next = (index + slugs.length) % slugs.length;
            setCurrent(next);
            window.location.hash = slugs[next];
        },
        // `key` stands for the slugs, which are a new array every render.
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [key],
    );

    useEffect(() => {
        const onKey = (event: KeyboardEvent) => {
            const target = event.target as HTMLElement | null;

            if (
                event.metaKey ||
                event.ctrlKey ||
                event.altKey ||
                target?.closest('input, textarea, select, [contenteditable]')
            ) {
                return;
            }

            if (event.key === 'j') {
                step(current + 1);
            } else if (event.key === 'k') {
                step(current - 1);
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [current, step]);

    return { current, step };
}

// ──────────────────────────────────────────────
// 3. MatchStrip
// ──────────────────────────────────────────────
// Sticky under the top bar on wide screens; on a phone it scrolls with
// the page, so it never covers half the screenshot.
export default function MatchStrip({
    matches,
    slugs,
    current,
    onStep,
    plainUrl,
}: MatchStripProps) {
    const isWords = matches.label.startsWith('Says: ');
    const count = slugs.length;
    const iconButton =
        'inline-grid size-10 shrink-0 place-items-center rounded-pill border border-line bg-surface text-ink transition-[background-color,transform] duration-150 hover:bg-surface-muted active:scale-[0.97] focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50';

    return (
        <div
            role="region"
            aria-label="Matches on this page"
            className="z-20 flex flex-wrap items-center gap-3 rounded-[28px] border border-line bg-surface p-2 shadow-rest md:sticky md:top-20"
        >
            <span className="inline-flex h-10 max-w-full min-w-0 items-center gap-2 rounded-pill bg-brand pr-1 pl-4 text-label text-on-brand">
                {isWords ? (
                    <ScanText
                        aria-hidden="true"
                        strokeWidth={1.75}
                        className="size-4 shrink-0"
                    />
                ) : null}
                <span className="truncate">{matches.label}</span>
                <Link
                    href={plainUrl}
                    preserveScroll
                    aria-label="Stop showing matches"
                    className="inline-grid size-8 shrink-0 place-items-center rounded-pill transition-colors duration-150 hover:bg-brand-hover focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                >
                    <X aria-hidden="true" className="size-4" />
                </Link>
            </span>
            <span
                aria-live="polite"
                className="text-label text-ink tabular-nums"
            >
                {count === 0
                    ? isWords
                        ? 'Only in the page title, not in a section'
                        : 'No section on this device'
                    : `Section ${current + 1} of ${count}`}
            </span>
            {count > 0 ? (
                <span className="flex gap-2">
                    <button
                        type="button"
                        onClick={() => onStep(current - 1)}
                        disabled={count < 2}
                        aria-label="Previous match"
                        title="Previous match (k)"
                        className={iconButton}
                    >
                        <ChevronUp aria-hidden="true" className="size-4" />
                    </button>
                    <button
                        type="button"
                        onClick={() => onStep(current + 1)}
                        disabled={count < 2}
                        aria-label="Next match"
                        title="Next match (j)"
                        className={iconButton}
                    >
                        <ChevronDown aria-hidden="true" className="size-4" />
                    </button>
                </span>
            ) : null}
            <Link
                href={matches.back}
                className={cn(
                    'inline-flex h-10 items-center rounded-pill px-4 text-label text-ink underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none',
                    'sm:ml-auto',
                )}
            >
                Back to results
            </Link>
        </div>
    );
}
