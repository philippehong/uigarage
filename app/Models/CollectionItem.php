<?php

/**
 * CollectionItem
 *
 * One saved page or section in a collection (spec 009, US3). `page_id`
 * is always set (a section's own page), `section_id` only for sections.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. key()     - "page:12" / "section:34", the unique item key
 * 2. Relations - collection, page, section
 * ---------------------------------------------------------
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $collection_id
 * @property int $page_id
 * @property int|null $section_id
 * @property string $item_key
 * @property Carbon|null $created_at
 */
class CollectionItem extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['page_id', 'section_id', 'item_key'];

    // ──────────────────────────────────────────────
    // 1. key()
    // ──────────────────────────────────────────────
    public static function key(string $type, int $id): string
    {
        return "{$type}:{$id}";
    }

    // ──────────────────────────────────────────────
    // 2. Relations
    // ──────────────────────────────────────────────
    /** @return BelongsTo<Collection, $this> */
    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class);
    }

    /** @return BelongsTo<Page, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    /** @return BelongsTo<Section, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }
}
