<?php

/**
 * Keyword
 *
 * A free keyword such as "bento grid". Approved keywords are public, pending ones wait for an editor.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Attributes - fillable columns
 * 2. Relations  - sections()
 * ---------------------------------------------------------
 *
 * @see Database\Seeders\TaxonomySeeder - loads the starting values
 */

namespace App\Models;

use App\Enums\KeywordStatus;
use Database\Factories\KeywordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property KeywordStatus $status
 */
#[Fillable(['name', 'slug', 'status'])]
class Keyword extends Model
{
    // ──────────────────────────────────────────────
    // 1. Attributes
    // ──────────────────────────────────────────────
    // Editors may rename a value, but its slug is a public URL, so the
    // seeder and the admin never change a slug once it exists.
    /** @use HasFactory<KeywordFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['status' => KeywordStatus::class];
    }

    // ──────────────────────────────────────────────
    // 2. Relations
    // ──────────────────────────────────────────────
    /** @return BelongsToMany<Section, $this> */
    public function sections(): BelongsToMany
    {
        return $this->belongsToMany(Section::class);
    }
}
