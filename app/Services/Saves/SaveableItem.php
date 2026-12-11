<?php

/**
 * SaveableItem
 *
 * Turns "page 12" or "section 34" into the columns a collection item
 * stores, or null when it cannot be saved: only published pages and
 * visible sections on published pages (spec 009, FR-014).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. resolve() - page_id, section_id, item_key, or null
 * ---------------------------------------------------------
 */

namespace App\Services\Saves;

use App\Models\CollectionItem;
use App\Models\Page;
use App\Models\Section;

class SaveableItem
{
    // ──────────────────────────────────────────────
    // 1. resolve()
    // ──────────────────────────────────────────────
    /** @return array{page_id: int, section_id: int|null, item_key: string}|null */
    public static function resolve(string $type, int $id): ?array
    {
        if ($type === 'page') {
            $visible = Page::query()->publiclyVisible()->whereKey($id)->exists();

            return $visible ? ['page_id' => $id, 'section_id' => null, 'item_key' => CollectionItem::key('page', $id)] : null;
        }

        if ($type !== 'section') {
            return null;
        }

        $section = Section::query()->publiclyVisible()->whereKey($id)->first(['id', 'page_id']);

        if ($section === null || ! Page::query()->publiclyVisible()->whereKey($section->page_id)->exists()) {
            return null;
        }

        return ['page_id' => $section->page_id, 'section_id' => $section->id, 'item_key' => CollectionItem::key('section', $section->id)];
    }
}
