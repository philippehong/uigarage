<?php

/**
 * ColorBucket
 *
 * A named colour bucket: a hue (Blue) or a tone (Dark). Sections are tagged with them for colour search.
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

use App\Enums\ColorBucketKind;
use Database\Factories\ColorBucketFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property ColorBucketKind $kind
 * @property string|null $swatch
 */
#[Fillable(['kind', 'name', 'slug', 'swatch', 'position'])]
class ColorBucket extends Model
{
    // ──────────────────────────────────────────────
    // 1. Attributes
    // ──────────────────────────────────────────────
    // Editors may rename a value, but its slug is a public URL, so the
    // seeder and the admin never change a slug once it exists.
    /** @use HasFactory<ColorBucketFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['kind' => ColorBucketKind::class];
    }

    // ──────────────────────────────────────────────
    // 2. Relations
    // ──────────────────────────────────────────────
    /** @return BelongsToMany<Section, $this> */
    public function sections(): BelongsToMany
    {
        return $this->belongsToMany(Section::class)->withPivot('role');
    }
}
