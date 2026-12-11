<?php

/**
 * Collection
 *
 * A person's named list of saved pages and sections (spec 009, US3).
 * Private: every query goes through the owner's collections() relation.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Limits    - names, collections per person, items per collection
 * 2. Relations - owner, items
 * ---------------------------------------------------------
 *
 * @see App\Models\CollectionItem
 */

namespace App\Models;

use Database\Factories\CollectionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property int|null $items_count
 */
class Collection extends Model
{
    /** @use HasFactory<CollectionFactory> */
    use HasFactory;

    // ──────────────────────────────────────────────
    // 1. Limits
    // ──────────────────────────────────────────────
    public const MAX_NAME = 60;

    public const MAX_PER_USER = 200;

    public const MAX_ITEMS = 5000;

    protected $fillable = ['name'];

    // ──────────────────────────────────────────────
    // 2. Relations
    // ──────────────────────────────────────────────
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<CollectionItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(CollectionItem::class);
    }
}
