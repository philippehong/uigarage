<?php

/**
 * PageType
 *
 * One page type, such as Home or Pricing.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Attributes - fillable columns
 * 2. Relations  - pages()
 * ---------------------------------------------------------
 *
 * @see Database\Seeders\TaxonomySeeder - loads the starting values
 */

namespace App\Models;

use Database\Factories\PageTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 */
#[Fillable(['name', 'slug', 'position'])]
class PageType extends Model
{
    // ──────────────────────────────────────────────
    // 1. Attributes
    // ──────────────────────────────────────────────
    // Editors may rename a value, but its slug is a public URL, so the
    // seeder and the admin never change a slug once it exists.
    /** @use HasFactory<PageTypeFactory> */
    use HasFactory;

    // ──────────────────────────────────────────────
    // 2. Relations
    // ──────────────────────────────────────────────
    /** @return HasMany<Page, $this> */
    public function pages(): HasMany
    {
        return $this->hasMany(Page::class);
    }
}
