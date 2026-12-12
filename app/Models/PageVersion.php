<?php

/**
 * PageVersion
 *
 * A published state of a page, kept when the page is captured again a
 * year later (spec 010). It holds the capture dates, the master images
 * and the section cuts, so the old crops can be cut again at any time.
 * Internal only: nothing public reads it.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Attributes - fillable, casts
 * 2. Relations  - page()
 * ---------------------------------------------------------
 *
 * @see App\Services\Versions\PageVersions - writes it
 */

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $page_id
 * @property int $number
 * @property CarbonImmutable|null $captured_at
 * @property CarbonImmutable|null $published_at
 * @property list<array<string, mixed>> $captures
 * @property list<array<string, mixed>> $sections
 */
#[Fillable(['page_id', 'number', 'captured_at', 'published_at', 'captures', 'sections'])]
#[Hidden(['captures'])]
class PageVersion extends Model
{
    // ──────────────────────────────────────────────
    // 1. Attributes
    // ──────────────────────────────────────────────
    // captures is hidden: it holds private master paths, like Capture.
    protected function casts(): array
    {
        return [
            'captured_at' => 'datetime',
            'published_at' => 'datetime',
            'captures' => 'array',
            'sections' => 'array',
        ];
    }

    // ──────────────────────────────────────────────
    // 2. Relations
    // ──────────────────────────────────────────────
    /** @return BelongsTo<Page, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }
}
