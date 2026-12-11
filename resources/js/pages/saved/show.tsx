/**
 * Saved collection
 *
 * /saved/{collection} (spec 009, US3): one collection's pages and
 * sections, newest first. The owner can rename it, delete it, or remove
 * one item. When Pro has ended the items stay on the server and the page
 * shows the name, the count and a way back to Pro.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types         - props
 * 2. SavedShow     - header, locked note, grid or empty state
 * 3. RenameForm    - inline name field (PATCH)
 * 4. DeleteButton  - confirm dialog, then DELETE
 * 5. ItemCard      - image, title, website, Remove
 * ---------------------------------------------------------
 *
 * Data source: App\Http\Controllers\Saves\CollectionController::show
 */

import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Pencil, Trash2, X } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import LockedNote from '@/components/public/saves-locked-note';
import SiteIcon from '@/components/public/site-icon';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import type { SavedItem } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
type Props = {
    locked: boolean;
    collection: { id: number; name: string; items_count: number };
    items: SavedItem[];
};

// ──────────────────────────────────────────────
// 2. SavedShow
// ──────────────────────────────────────────────
export default function SavedShow({ locked, collection, items }: Props) {
    const [renaming, setRenaming] = useState(false);
    const count = `${collection.items_count} ${collection.items_count === 1 ? 'item' : 'items'}`;

    return (
        <>
            <Head title={collection.name} />
            <div className="grid gap-8">
                <header className="grid gap-3">
                    <Link
                        href="/saved"
                        className="inline-flex w-fit items-center gap-2 rounded-pill text-label text-ink-muted hover:text-ink"
                    >
                        <ArrowLeft aria-hidden="true" className="size-4" />
                        Saved
                    </Link>
                    <div className="flex flex-wrap items-center justify-between gap-4">
                        {renaming ? (
                            <RenameForm
                                collection={collection}
                                onDone={() => setRenaming(false)}
                            />
                        ) : (
                            <div className="grid min-w-0 gap-1">
                                <h1 className="truncate text-h1 text-ink">
                                    {collection.name}
                                </h1>
                                <p className="text-body text-ink-muted">
                                    {count}
                                </p>
                            </div>
                        )}
                        {locked || renaming ? null : (
                            <div className="flex gap-2">
                                <button
                                    type="button"
                                    onClick={() => setRenaming(true)}
                                    className="inline-flex h-10 items-center gap-2 rounded-pill border border-line bg-surface px-4 text-label text-ink hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                                >
                                    <Pencil
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                    Rename
                                </button>
                                <DeleteButton collection={collection} />
                            </div>
                        )}
                    </div>
                </header>

                {locked ? <LockedNote /> : null}

                {!locked && items.length === 0 ? (
                    <p className="rounded-lg border border-line bg-surface p-8 text-center text-body text-ink-muted">
                        This collection is empty. Press Save on any page or
                        section to add it here.
                    </p>
                ) : null}

                {items.length > 0 ? (
                    <ul className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        {items.map((item) => (
                            <li key={item.key}>
                                <ItemCard
                                    item={item}
                                    collectionId={collection.id}
                                />
                            </li>
                        ))}
                    </ul>
                ) : null}
            </div>
        </>
    );
}

// ──────────────────────────────────────────────
// 3. RenameForm
// ──────────────────────────────────────────────
// Escape or Cancel leaves the name as it was.
function RenameForm({
    collection,
    onDone,
}: {
    collection: Props['collection'];
    onDone: () => void;
}) {
    const { data, setData, patch, processing, errors } = useForm({
        name: collection.name,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        patch(`/saved/${collection.id}`, {
            preserveScroll: true,
            onSuccess: onDone,
        });
    };

    return (
        <form onSubmit={submit} className="grid min-w-0 flex-1 gap-1">
            <div className="flex flex-wrap gap-2">
                <label htmlFor="rename-collection" className="sr-only">
                    Collection name
                </label>
                <input
                    id="rename-collection"
                    autoFocus
                    value={data.name}
                    maxLength={60}
                    aria-invalid={errors.name ? true : undefined}
                    aria-describedby={errors.name ? 'rename-error' : undefined}
                    onChange={(event) => setData('name', event.target.value)}
                    onKeyDown={(event) => {
                        if (event.key === 'Escape') {
                            onDone();
                        }
                    }}
                    className="h-11 min-w-0 flex-1 rounded-pill border border-line bg-surface px-4 text-h3 text-ink focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none sm:max-w-md"
                />
                <button
                    type="submit"
                    disabled={processing}
                    className="inline-flex h-11 items-center rounded-pill bg-brand px-5 text-label text-on-brand hover:bg-brand-hover focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none disabled:opacity-60"
                >
                    Save name
                </button>
                <button
                    type="button"
                    onClick={onDone}
                    className="inline-flex h-11 items-center rounded-pill px-4 text-label text-ink-muted hover:text-ink"
                >
                    Cancel
                </button>
            </div>
            {errors.name ? (
                <p id="rename-error" className="px-4 text-caption text-danger">
                    {errors.name}
                </p>
            ) : null}
        </form>
    );
}

// ──────────────────────────────────────────────
// 4. DeleteButton
// ──────────────────────────────────────────────
// Deleting removes the collection only. The pages stay in the library.
function DeleteButton({ collection }: { collection: Props['collection'] }) {
    const [processing, setProcessing] = useState(false);

    const destroy = () => {
        router.delete(`/saved/${collection.id}`, {
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
        });
    };

    return (
        <Dialog>
            <DialogTrigger asChild>
                <button
                    type="button"
                    className="inline-flex h-10 items-center gap-2 rounded-pill border border-line bg-surface px-4 text-label text-danger hover:bg-danger-soft focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                >
                    <Trash2 aria-hidden="true" className="size-4" />
                    Delete
                </button>
            </DialogTrigger>
            <DialogContent className="rounded-lg border-line bg-surface text-ink">
                <DialogTitle className="text-h3">
                    Delete {collection.name}?
                </DialogTitle>
                <DialogDescription className="text-body text-ink-muted">
                    The collection and its list go away. The pages and sections
                    stay on UI Garage.
                </DialogDescription>
                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <button
                            type="button"
                            className="inline-flex h-10 items-center rounded-pill px-4 text-label text-ink-muted hover:text-ink"
                        >
                            Cancel
                        </button>
                    </DialogClose>
                    <button
                        type="button"
                        onClick={destroy}
                        disabled={processing}
                        className="inline-flex h-10 items-center rounded-pill bg-danger px-4 text-label text-bg hover:opacity-90 focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none disabled:opacity-60"
                    >
                        Delete collection
                    </button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

// ──────────────────────────────────────────────
// 5. ItemCard
// ──────────────────────────────────────────────
// The card links to the page (a section opens on its anchor). Remove is
// a separate button on top, so it is not inside the link.
function ItemCard({
    item,
    collectionId,
}: {
    item: SavedItem;
    collectionId: number;
}) {
    const [removing, setRemoving] = useState(false);
    const subtitle =
        item.kind === 'section'
            ? `${item.type ?? 'Section'} on ${item.page_title ?? 'a page'}`
            : (item.type ?? 'Page');

    const remove = () => {
        router.delete(`/saved/${collectionId}/items`, {
            data: { type: item.kind, id: item.id },
            preserveScroll: true,
            onStart: () => setRemoving(true),
            onFinish: () => setRemoving(false),
        });
    };

    return (
        <div className="relative">
            <Link
                href={item.url}
                className="group block rounded-lg border border-line bg-surface p-3 shadow-rest transition-transform duration-150 ease-out hover:-translate-y-0.5 hover:shadow-hover focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
            >
                <div className="aspect-[4/3] overflow-hidden rounded-md bg-surface-sunken">
                    {item.image ? (
                        <img
                            src={item.image.src}
                            width={item.image.width}
                            height={item.image.height}
                            alt=""
                            loading="lazy"
                            decoding="async"
                            className="size-full object-cover object-top"
                        />
                    ) : (
                        <span className="flex size-full items-center justify-center text-small text-ink-subtle">
                            Preview coming soon
                        </span>
                    )}
                </div>
                <div className="flex items-center gap-3 px-1 pt-3">
                    <SiteIcon
                        name={item.website.name}
                        icon={item.website.icon}
                    />
                    <span className="min-w-0">
                        <span className="block truncate text-label text-ink">
                            {item.title}
                        </span>
                        <span className="block truncate text-small text-ink-muted">
                            {item.website.name} · {subtitle}
                        </span>
                    </span>
                </div>
            </Link>
            <button
                type="button"
                onClick={remove}
                disabled={removing}
                aria-label={`Remove ${item.title} from this collection`}
                title="Remove"
                className="absolute top-5 right-5 grid size-8 place-items-center rounded-pill bg-surface/90 text-ink shadow-rest backdrop-blur hover:bg-surface focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none disabled:opacity-60"
            >
                <X aria-hidden="true" className="size-4" />
            </button>
        </div>
    );
}
