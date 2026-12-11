<?php

/**
 * SectionCutEdit
 *
 * One logged change an editor made to the cut lines of a page on the
 * review screen: a line moved, a section split in two, or two sections
 * merged. `review:lessons` reads these rows (spec 007).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Constants  - the three actions
 * 2. Attributes - fillable, casts
 * 3. Relations  - page(), user()
 * ---------------------------------------------------------
 *
 * @see App\Services\Review\SectionCutService - writes the rows
 * @see App\Console\Commands\ReviewLessonsCommand - reads them
 */

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $page_id
 * @property int|null $user_id
 * @property int|null $section_id
 * @property string $device
 * @property string $action
 * @property string|null $heading
 * @property array{y: int, height: int}|null $box_before
 * @property array{y: int, height: int}|null $box_after
 * @property CarbonImmutable $created_at
 * @property-read Page $page
 * @property-read User|null $user
 */
#[Fillable(['section_id', 'device', 'action', 'heading', 'box_before', 'box_after'])]
class SectionCutEdit extends Model
{
    // ──────────────────────────────────────────────
    // 1. Constants
    // ──────────────────────────────────────────────
    public const MOVE = 'move';

    public const SPLIT = 'split';

    public const MERGE = 'merge';

    // A section drawn over an area no section covered (a missed menu bar).
    public const ADD = 'add';

    // A block removed on purpose: not a section, its area left uncovered.
    public const REMOVE = 'remove';

    // ──────────────────────────────────────────────
    // 2. Attributes
    // ──────────────────────────────────────────────
    // page_id and user_id are set by the service, never mass assigned.
    protected function casts(): array
    {
        return [
            'box_before' => 'array',
            'box_after' => 'array',
        ];
    }

    // ──────────────────────────────────────────────
    // 3. Relations
    // ──────────────────────────────────────────────
    /** @return BelongsTo<Page, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
