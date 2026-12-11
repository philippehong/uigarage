<?php

/**
 * SectionCutEdit
 *
 * One logged fix an editor made on the review screen: a cut line moved,
 * a section split, merged, added or removed (spec 007), and since spec
 * 008 a type change, a rejection or a restore too. Each row keeps a small
 * context snapshot of the block, so the fix can teach later captures
 * (PageMemory) and the AI type check (SectionTypeChecker) even after the
 * section itself is gone. `review:lessons` reads these rows.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Constants  - the actions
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
 * @property int|null $website_id
 * @property int|null $user_id
 * @property int|null $section_id
 * @property string $device
 * @property string $action
 * @property string|null $heading
 * @property array{y: int, height: int}|null $box_before
 * @property array{y: int, height: int}|null $box_after
 * @property string|null $type_before section type slug before a retype
 * @property string|null $type_after section type slug after a retype
 * @property array<string, mixed>|null $context see ReviewFixLog::context()
 * @property CarbonImmutable $created_at
 * @property-read Page $page
 * @property-read User|null $user
 */
#[Fillable(['section_id', 'device', 'action', 'heading', 'box_before', 'box_after', 'type_before', 'type_after', 'context'])]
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

    // Spec 008: the editor picked another section type.
    public const RETYPE = 'retype';

    // Spec 008: a section rejected with a reason, or restored.
    public const REJECT = 'reject';

    public const RESTORE = 'restore';

    // The actions that change boxes (the cut editor), as opposed to tags.
    public const CUT_ACTIONS = [self::MOVE, self::SPLIT, self::MERGE, self::ADD, self::REMOVE];

    // ──────────────────────────────────────────────
    // 2. Attributes
    // ──────────────────────────────────────────────
    // page_id, website_id and user_id are set by ReviewFixLog, never mass
    // assigned.
    protected function casts(): array
    {
        return [
            'box_before' => 'array',
            'box_after' => 'array',
            'context' => 'array',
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
