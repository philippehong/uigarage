<?php

/**
 * CollectionItemController
 *
 * Adds a page or section to one of the person's collections, or takes it
 * out (spec 009, FR-012). Saving twice changes nothing.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. store()   - save the item (idempotent), touch the collection
 * 2. destroy() - remove the item
 * ---------------------------------------------------------
 *
 * @see resources/js/components/public/save-popover.tsx
 */

namespace App\Http\Controllers\Saves;

use App\Http\Controllers\Controller;
use App\Http\Requests\Saves\SaveItemRequest;
use App\Models\Collection;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CollectionItemController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. store()
    // ──────────────────────────────────────────────
    // touch() moves the collection to the top of the list ("last used").
    public function store(SaveItemRequest $request, Collection $collection): RedirectResponse
    {
        $this->ensureOwner($request->user(), $collection);
        $columns = $request->itemColumns();

        if ($collection->items()->count() >= Collection::MAX_ITEMS) {
            throw ValidationException::withMessages(['id' => 'This collection is full ('.Collection::MAX_ITEMS.' items).']);
        }

        $collection->items()->firstOrCreate(['item_key' => $columns['item_key']], $columns);
        $collection->touch();

        Inertia::flash('toast', ['type' => 'success', 'message' => "Saved to {$collection->name}."]);

        return back();
    }

    // ──────────────────────────────────────────────
    // 2. destroy()
    // ──────────────────────────────────────────────
    public function destroy(SaveItemRequest $request, Collection $collection): RedirectResponse
    {
        $this->ensureOwner($request->user(), $collection);

        $collection->items()->where('item_key', $request->itemColumns()['item_key'])->delete();
        $collection->touch();

        return back();
    }

    private function ensureOwner(mixed $user, Collection $collection): void
    {
        abort_unless($user instanceof User && $collection->user_id === $user->id, 404);
    }
}
