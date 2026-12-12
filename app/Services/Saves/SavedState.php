<?php

/**
 * SavedState
 *
 * What the page view needs for its Save buttons (spec 009, FR-016): the
 * person's collections, and which of them already hold this page and
 * each of its sections. Two queries for the whole page, never one per
 * section.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. forPage() - props for the page view (null when saves are off)
 * ---------------------------------------------------------
 *
 * @see resources/js/components/public/save-popover.tsx
 */

namespace App\Services\Saves;

use App\Features\Saves;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\Page;
use App\Models\User;
use App\Support\ReleaseFlags;

class SavedState
{
    // ──────────────────────────────────────────────
    // 1. forPage()
    // ──────────────────────────────────────────────
    // `saved` maps an item key ("page:12", "section:34") to the ids of
    // the collections that hold it. Visitors and free members still get
    // the block (with no collections), so the Save button can show the
    // paywall; null means the feature is off and the button is hidden.
    /** @return array{can_save: bool, collections: list<array{id: int, name: string, items_count: int}>, saved: array<string, list<int>>}|null */
    public static function forPage(Page $page, ?User $user): ?array
    {
        if (! ReleaseFlags::active(Saves::NAME, $user)) {
            return null;
        }

        if ($user === null || ! $user->hasVerifiedEmail()) {
            return ['can_save' => false, 'collections' => [], 'saved' => []];
        }

        $collections = $user->collections()
            ->withCount('items')
            ->orderByDesc('updated_at')
            ->get(['id', 'name', 'updated_at']);

        $saved = [];
        CollectionItem::query()
            ->whereIn('collection_id', $collections->modelKeys())
            ->where('page_id', $page->id)
            ->get(['collection_id', 'item_key'])
            ->each(function (CollectionItem $item) use (&$saved) {
                $saved[$item->item_key][] = $item->collection_id;
            });

        return [
            'can_save' => true,
            'collections' => array_values($collections->map(fn (Collection $collection) => [
                'id' => $collection->id,
                'name' => $collection->name,
                'items_count' => (int) $collection->items_count,
            ])->all()),
            'saved' => $saved,
        ];
    }
}
