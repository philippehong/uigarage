<?php

/**
 * Style
 *
 * A visual style, such as Minimal or Brutalist. Sections and websites get 1 to 3.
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

use Database\Factories\StyleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 */
#[Fillable(['name', 'slug', 'position'])]
class Style extends Model
{
    // ──────────────────────────────────────────────
    // 1. Attributes
    // ──────────────────────────────────────────────
    // Editors may rename a value, but its slug is a public URL, so the
    // seeder and the admin never change a slug once it exists.
    /** @use HasFactory<StyleFactory> */
    use HasFactory;

    // ──────────────────────────────────────────────
    // 2. Relations
    // ──────────────────────────────────────────────
    /** @return BelongsToMany<Section, $this> */
    public function sections(): BelongsToMany
    {
        return $this->belongsToMany(Section::class);
    }
}
