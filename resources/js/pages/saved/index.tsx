/**
 * Saved
 *
 * /saved (spec 009, US3): the signed-in person's collections, newest
 * used first, each with the last saved image as its cover. Pro members
 * can make a new collection here. When Pro has ended the collections
 * stay listed with a lock and a way back to Pro; nothing is deleted.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types           - props
 * 2. SavedIndex      - header, locked note, grid or empty state
 * 3. CollectionCard  - cover, name, item count
 * 4. CreateForm      - name field that posts to /saved
 * ---------------------------------------------------------
 *
 * Data source: App\Http\Controllers\Saves\CollectionController::index
 */

import { Head, Link, useForm } from '@inertiajs/react';
import { Bookmark, Lock, Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import LockedNote from '@/components/public/saves-locked-note';
import type { SavedCollectionCard } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
type Props = {
    locked: boolean;
    collections: SavedCollectionCard[];
};

// ──────────────────────────────────────────────
// 2. SavedIndex
// ──────────────────────────────────────────────
export default function SavedIndex({ locked, collections }: Props) {
    return (
        <>
            <Head title="Saved" />
            <div className="grid gap-8">
                <header className="flex flex-wrap items-end justify-between gap-4">
                    <div className="grid gap-2">
                        <h1 className="text-h1 text-ink">Saved</h1>
                        <p className="text-body text-ink-muted">
                            Pages and sections you kept, in your own
                            collections.
                        </p>
                    </div>
                    {locked ? null : <CreateForm />}
                </header>

                {locked ? <LockedNote /> : null}

                {collections.length > 0 ? (
                    <ul className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        {collections.map((collection) => (
                            <li key={collection.id}>
                                <CollectionCard
                                    collection={collection}
                                    locked={locked}
                                />
                            </li>
                        ))}
                    </ul>
                ) : locked ? null : (
                    <div className="grid justify-items-center gap-3 rounded-lg border border-line bg-surface p-10 text-center">
                        <Bookmark
                            aria-hidden="true"
                            className="size-8 text-ink-subtle"
                        />
                        <p className="text-h3 text-ink">Nothing saved yet</p>
                        <p className="max-w-sm text-body text-ink-muted">
                            Press Save on any page or section. It lands in a
                            collection here.
                        </p>
                        <Link
                            href="/pages"
                            className="mt-2 inline-flex h-10 items-center rounded-pill border border-line px-4 text-label text-ink hover:bg-surface-muted"
                        >
                            Browse pages
                        </Link>
                    </div>
                )}
            </div>
        </>
    );
}

// ──────────────────────────────────────────────
// 3. CollectionCard
// ──────────────────────────────────────────────
function CollectionCard({
    collection,
    locked,
}: {
    collection: SavedCollectionCard;
    locked: boolean;
}) {
    const count = `${collection.items_count} ${collection.items_count === 1 ? 'item' : 'items'}`;

    return (
        <Link
            href={`/saved/${collection.id}`}
            className="group block rounded-lg border border-line bg-surface p-3 shadow-rest transition-transform duration-150 ease-out hover:-translate-y-0.5 hover:shadow-hover focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
        >
            <div className="aspect-[4/3] overflow-hidden rounded-md bg-surface-sunken">
                {collection.cover && !locked ? (
                    <img
                        src={collection.cover.src}
                        width={collection.cover.width}
                        height={collection.cover.height}
                        alt=""
                        loading="lazy"
                        decoding="async"
                        className="size-full object-cover object-top"
                    />
                ) : (
                    <span className="flex size-full items-center justify-center text-ink-subtle">
                        {locked ? (
                            <Lock aria-hidden="true" className="size-6" />
                        ) : (
                            <Bookmark aria-hidden="true" className="size-6" />
                        )}
                    </span>
                )}
            </div>
            <div className="grid gap-0.5 px-1 pt-3">
                <span className="block truncate text-label text-ink">
                    {collection.name}
                </span>
                <span className="block text-small text-ink-muted">
                    {count}
                    {locked ? <span className="sr-only"> (locked)</span> : null}
                </span>
            </div>
        </Link>
    );
}

// ──────────────────────────────────────────────
// 4. CreateForm
// ──────────────────────────────────────────────
function CreateForm() {
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        post('/saved', {
            preserveScroll: true,
            onSuccess: () => reset('name'),
        });
    };

    return (
        <form onSubmit={submit} className="grid gap-1">
            <div className="flex gap-2">
                <label htmlFor="collection-name" className="sr-only">
                    Collection name
                </label>
                <input
                    id="collection-name"
                    value={data.name}
                    maxLength={60}
                    placeholder="New collection"
                    aria-invalid={errors.name ? true : undefined}
                    aria-describedby={
                        errors.name ? 'collection-name-error' : undefined
                    }
                    onChange={(event) => setData('name', event.target.value)}
                    className="h-10 w-56 rounded-pill border border-line bg-surface px-4 text-body text-ink placeholder:text-ink-subtle focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                />
                <button
                    type="submit"
                    disabled={processing}
                    className="inline-flex h-10 items-center gap-2 rounded-pill bg-brand px-4 text-label text-on-brand hover:bg-brand-hover focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none disabled:opacity-60"
                >
                    <Plus aria-hidden="true" className="size-4" />
                    Create
                </button>
            </div>
            {errors.name ? (
                <p
                    id="collection-name-error"
                    className="px-4 text-caption text-danger"
                >
                    {errors.name}
                </p>
            ) : null}
        </form>
    );
}
