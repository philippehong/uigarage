<?php

/**
 * Industry
 *
 * An industry. Two levels: parents (Fintech and finance) and children (Payments).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Attributes - fillable columns
 * 2. Relations  - parent(), children()
 * ---------------------------------------------------------
 *
 * @see Database\Seeders\TaxonomySeeder - loads the starting values
 */

namespace App\Models;

use Database\Factories\IndustryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property int|null $parent_id
 */
#[Fillable(['parent_id', 'name', 'slug', 'position'])]
class Industry extends Model
{
    // ──────────────────────────────────────────────
    // 1. Attributes
    // ──────────────────────────────────────────────
    // Editors may rename a value, but its slug is a public URL, so the
    // seeder and the admin never change a slug once it exists.
    /** @use HasFactory<IndustryFactory> */
    use HasFactory;

    // ──────────────────────────────────────────────
    // 2. Relations
    // ──────────────────────────────────────────────
    /** @return BelongsTo<Industry, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Industry::class, 'parent_id');
    }

    /** @return HasMany<Industry, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(Industry::class, 'parent_id')->orderBy('position');
    }
}
