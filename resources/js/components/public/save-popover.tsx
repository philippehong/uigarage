/**
 * SavePopover
 *
 * The Save button for a page or a section (spec 009, US3). Saves are
 * free since spec 011: every verified member gets a popover that lists
 * their collections with a check on the ones that already hold the item,
 * plus a field to make a new collection and save into it in one step.
 * Guests (and unverified members) get a Save link to sign in first.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types & helpers - props, itemKey()
 * 2. SavePopover     - sign-in link, or trigger + popover
 * 3. CollectionList  - one toggle row per collection
 * 4. NewCollection   - name field that creates and saves
 * ---------------------------------------------------------
 *
 * Dependencies: ui/popover
 * Data source: SavesState from App\Services\Saves\SavedState
 * Routes: POST /saved, POST|DELETE /saved/{collection}/items
 */

import { Link, router } from '@inertiajs/react';
import { Bookmark, Check, Plus } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { cn } from '@/lib/utils';
import type { SavesState, SaveTarget } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types & helpers
// ──────────────────────────────────────────────
type Props = {
    saves: SavesState;
    target: SaveTarget;
    /** What is being saved, for screen readers ("Pricing page"). */
    label: string;
    /** Icon-only button for the section rows. */
    compact?: boolean;
    className?: string;
};

// Same key the server stores (CollectionItem::key()).
export function itemKey(target: SaveTarget): string {
    return `${target.type}:${target.id}`;
}

// Every request keeps the scroll and the open popover; the server sends
// back fresh `saves` props and a toast.
const VISIT_OPTIONS = { preserveScroll: true, preserveState: true } as const;

// ──────────────────────────────────────────────
// 2. SavePopover
// ──────────────────────────────────────────────
export default function SavePopover({
    saves,
    target,
    label,
    compact = false,
    className,
}: Props) {
    const savedIn = saves.saved[itemKey(target)] ?? [];
    const isSaved = savedIn.length > 0;

    // An account is needed only to save (Philippe, 2026-12-12). Login
    // sends people back here afterwards (Fortify's intended URL).
    if (!saves.can_save) {
        return (
            <Link
                href="/login"
                aria-label={`Sign in to save ${label}`}
                title="Sign in to save"
                className={cn(
                    'inline-flex shrink-0 items-center justify-center gap-2 rounded-pill text-label text-ink transition-colors duration-150 hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none',
                    compact
                        ? 'size-9'
                        : 'h-10 border border-line bg-surface px-4',
                    className,
                )}
            >
                <Bookmark aria-hidden="true" className="size-4" />
                {compact ? null : 'Save'}
            </Link>
        );
    }

    return (
        <Popover>
            <PopoverTrigger asChild>
                <button
                    type="button"
                    aria-label={compact ? `Save ${label}` : undefined}
                    title={compact ? `Save ${label}` : undefined}
                    className={cn(
                        'inline-flex shrink-0 items-center justify-center gap-2 rounded-pill text-label transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none',
                        compact
                            ? 'size-7 text-ink-muted hover:bg-surface hover:text-ink'
                            : 'h-10 border border-line bg-surface px-4 text-ink hover:bg-surface-muted',
                        isSaved && 'text-ink',
                        className,
                    )}
                >
                    <Bookmark
                        aria-hidden="true"
                        className={cn(
                            compact ? 'size-3.5' : 'size-4',
                            isSaved && 'fill-current',
                        )}
                    />
                    {compact ? null : isSaved ? 'Saved' : 'Save'}
                </button>
            </PopoverTrigger>
            <PopoverContent align="end" className="w-72 p-3">
                <p className="px-2 pt-1 pb-2 text-label text-ink">Save to</p>
                <CollectionList
                    saves={saves}
                    target={target}
                    savedIn={savedIn}
                />
                <NewCollection target={target} />
                <Link
                    href="/saved"
                    className="mt-1 block rounded-pill px-2 py-1.5 text-small text-ink-muted underline-offset-4 hover:text-ink hover:underline"
                >
                    View saved
                </Link>
            </PopoverContent>
        </Popover>
    );
}

// ──────────────────────────────────────────────
// 3. CollectionList
// ──────────────────────────────────────────────
// Each row is a checkbox-like button: pressing a checked row removes the
// item from that collection, pressing an empty one adds it.
function CollectionList({
    saves,
    target,
    savedIn,
}: {
    saves: SavesState;
    target: SaveTarget;
    savedIn: number[];
}) {
    const [busyId, setBusyId] = useState<number | null>(null);

    if (saves.collections.length === 0) {
        return (
            <p className="px-2 pb-2 text-small text-ink-muted">
                No collections yet. Name your first one below.
            </p>
        );
    }

    const toggle = (collectionId: number, checked: boolean) => {
        const url = `/saved/${collectionId}/items`;
        const options = {
            ...VISIT_OPTIONS,
            onFinish: () => setBusyId(null),
        };

        setBusyId(collectionId);

        if (checked) {
            router.delete(url, { ...options, data: target });
        } else {
            router.post(url, target, options);
        }
    };

    return (
        <ul className="grid max-h-60 gap-0.5 overflow-y-auto pb-2">
            {saves.collections.map((collection) => {
                const checked = savedIn.includes(collection.id);

                return (
                    <li key={collection.id}>
                        <button
                            type="button"
                            role="checkbox"
                            aria-checked={checked}
                            disabled={busyId !== null}
                            onClick={() => toggle(collection.id, checked)}
                            className="flex w-full items-center gap-3 rounded-md px-2 py-2 text-left hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none disabled:opacity-60"
                        >
                            <span
                                aria-hidden="true"
                                className={cn(
                                    'grid size-5 shrink-0 place-items-center rounded-[6px] border',
                                    checked
                                        ? 'border-ink bg-ink text-bg'
                                        : 'border-line-strong',
                                )}
                            >
                                {checked ? (
                                    <Check className="size-3.5" />
                                ) : null}
                            </span>
                            <span className="min-w-0 flex-1 truncate text-body text-ink">
                                {collection.name}
                            </span>
                            <span className="text-caption text-ink-subtle">
                                {collection.items_count}
                            </span>
                        </button>
                    </li>
                );
            })}
        </ul>
    );
}

// ──────────────────────────────────────────────
// 4. NewCollection
// ──────────────────────────────────────────────
// One field: the name. Creating also saves the item into it, so a new
// member never needs two steps for their first save.
function NewCollection({ target }: { target: SaveTarget }) {
    const [name, setName] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (name.trim() === '') {
            setError('Give the collection a name.');

            return;
        }

        router.post(
            '/saved',
            { name, item: target },
            {
                ...VISIT_OPTIONS,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => {
                    setName('');
                    setError(null);
                },
                onError: (errors) => {
                    setError(
                        errors.name ??
                            errors['item.id'] ??
                            'Could not create the collection. Try again.',
                    );
                },
            },
        );
    };

    return (
        <form
            onSubmit={submit}
            className="grid gap-1 border-t border-line pt-3"
        >
            <label htmlFor="new-collection" className="sr-only">
                New collection name
            </label>
            <div className="flex gap-2">
                <input
                    id="new-collection"
                    value={name}
                    maxLength={60}
                    placeholder="New collection"
                    aria-invalid={error ? true : undefined}
                    aria-describedby={
                        error ? 'new-collection-error' : undefined
                    }
                    onChange={(event) => {
                        setName(event.target.value);
                        setError(null);
                    }}
                    className="h-9 min-w-0 flex-1 rounded-pill border border-line bg-surface px-3 text-small text-ink placeholder:text-ink-subtle focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                />
                <button
                    type="submit"
                    disabled={processing}
                    aria-label="Create collection"
                    className="grid size-9 shrink-0 place-items-center rounded-pill bg-brand text-on-brand hover:bg-brand-hover focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none disabled:opacity-60"
                >
                    <Plus aria-hidden="true" className="size-4" />
                </button>
            </div>
            {error ? (
                <p
                    id="new-collection-error"
                    className="px-2 text-caption text-danger"
                >
                    {error}
                </p>
            ) : null}
        </form>
    );
}
