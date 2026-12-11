<?php

/**
 * WebsiteStyleGuide
 *
 * The built style guide of one website (spec 006): fonts, type scale,
 * colour roles, spacing, radius, shadows and buttons as JSON version 1.
 * Rebuilt by BuildStyleGuideJob whenever a page of the site is published
 * or hidden.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Attributes - fillable, casts, rawData()
 * 2. Relations  - website()
 * ---------------------------------------------------------
 *
 * @see App\Services\StyleGuides\StyleGuideBuilder - builds `data`
 * @see specs/006-site-style-guide/contracts/style-guide-json.md
 */

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $website_id
 * @property int $version
 * @property array<string, mixed> $data Guide as shown: raw data with the website's edits applied
 * @property array<string, mixed>|null $raw_data Guide as built, before edits (null on older guides)
 * @property int $page_count
 * @property int $section_count
 * @property CarbonImmutable $built_at
 * @property-read Website $website
 */
#[Fillable(['website_id', 'version', 'data', 'raw_data', 'page_count', 'section_count', 'built_at'])]
class WebsiteStyleGuide extends Model
{
    // ──────────────────────────────────────────────
    // 1. Attributes
    // ──────────────────────────────────────────────
    protected function casts(): array
    {
        return [
            'data' => 'array',
            'raw_data' => 'array',
            'built_at' => 'datetime',
        ];
    }

    // The data before editors' changes. Older guides have no raw copy, so
    // their shown data is the raw data.
    /** @return array<string, mixed> */
    public function rawData(): array
    {
        return $this->raw_data ?? $this->data;
    }

    // ──────────────────────────────────────────────
    // 2. Relations
    // ──────────────────────────────────────────────
    /** @return BelongsTo<Website, $this> */
    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
