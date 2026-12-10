<?php

/**
 * Page
 *
 * One URL of a website (home, pricing), captured on up to three devices
 * and cut into sections. Moves through PageStatus from queued to published.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Attributes - fillable, casts
 * 2. Relations  - website, page type, captures, sections, reviewer
 * 3. Helpers    - capture(), isFirstPageOfWebsite()
 * 4. Scopes     - published(), inReview()
 * ---------------------------------------------------------
 *
 * @see App\Services\Station\StationResultWriter - fills it from the station
 * @see App\Services\Review\PageReviewService    - approve and reject
 * @see App\Jobs\PublishPageJob                  - the only code that publishes
 */

namespace App\Models;

use App\Enums\CaptureStep;
use App\Enums\Device;
use App\Enums\FailureReason;
use App\Enums\PageStatus;
use Carbon\CarbonImmutable;
use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $website_id
 * @property string $url
 * @property string $path
 * @property string $slug
 * @property string|null $title
 * @property int|null $page_type_id
 * @property string|null $description
 * @property PageStatus $status
 * @property CaptureStep|null $failed_step
 * @property FailureReason|null $failure_reason
 * @property string|null $failure_message
 * @property string|null $rejection_reason
 * @property bool $is_truncated
 * @property int $low_confidence_count
 * @property string|null $tagger_driver
 * @property string|null $tagger_model
 * @property string|null $prompt_version
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $published_at
 * @property-read Website $website
 */
#[Fillable(['website_id', 'url', 'path', 'slug', 'title', 'page_type_id', 'description'])]
class Page extends Model
{
    // ──────────────────────────────────────────────
    // 1. Attributes
    // ──────────────────────────────────────────────
    // Status, review and publish columns are not fillable: they only change
    // through the station writer, the review service and the publish job.
    /** @use HasFactory<PageFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => 'queued',
    ];

    protected function casts(): array
    {
        return [
            'status' => PageStatus::class,
            'failed_step' => CaptureStep::class,
            'failure_reason' => FailureReason::class,
            'is_truncated' => 'boolean',
            'reviewed_at' => 'datetime',
            'submitted_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    // ──────────────────────────────────────────────
    // 2. Relations
    // ──────────────────────────────────────────────
    /** @return BelongsTo<Website, $this> */
    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    /** @return BelongsTo<PageType, $this> */
    public function pageType(): BelongsTo
    {
        return $this->belongsTo(PageType::class);
    }

    /** @return HasMany<Capture, $this> */
    public function captures(): HasMany
    {
        return $this->hasMany(Capture::class);
    }

    /** @return HasMany<Section, $this> */
    public function sections(): HasMany
    {
        return $this->hasMany(Section::class)->orderBy('position');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    // ──────────────────────────────────────────────
    // 3. Helpers
    // ──────────────────────────────────────────────
    public function capture(Device $device): ?Capture
    {
        return $this->captures->firstWhere('device', $device);
    }

    // The website's industry, styles and description are set while the
    // first page is reviewed (spec FR-022). "First" means no other page of
    // this website was reviewed yet.
    public function isFirstPageOfWebsite(): bool
    {
        return ! Page::query()
            ->where('website_id', $this->website_id)
            ->whereKeyNot($this->id)
            ->whereIn('status', [PageStatus::Approved, PageStatus::Published])
            ->exists();
    }

    // ──────────────────────────────────────────────
    // 4. Scopes
    // ──────────────────────────────────────────────
    /** @param Builder<Page> $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', PageStatus::Published)->whereNotNull('published_at');
    }

    /** @param Builder<Page> $query */
    public function scopeInReview(Builder $query): void
    {
        $query->where('status', PageStatus::InReview);
    }
}
