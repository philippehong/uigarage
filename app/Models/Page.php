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
 * 2. Relations  - website, page type, captures, sections, reviewer, cutEdits, fonts, versions
 * 3. Helpers    - capture(), isFirstPageOfWebsite(), visibleSections(), imagesFor(),
 *                statusLabel(), statusColor(), isPublishing()
 * 4. Scopes     - published(), inReview(), publiclyVisible()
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
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $website_id
 * @property string $url
 * @property string $path
 * @property string $slug
 * @property string|null $retake_reason why an editor asked for a new screenshot
 * @property string|null $title our display name ("GitHub Pricing"), see App\Support\PageTitle
 * @property string|null $original_title the site's own HTML title
 * @property string|null $meta_description the site's meta description
 * @property string|null $og_title
 * @property string|null $og_description
 * @property string|null $og_image_url the site's own og:image address
 * @property array{path: string, width: int, height: int, source_url: string}|null $og_image our AVIF copy
 * @property CarbonImmutable|null $meta_checked_at
 * @property int|null $page_type_id
 * @property string|null $description
 * @property PageStatus $status
 * @property CaptureStep|null $failed_step
 * @property FailureReason|null $failure_reason
 * @property string|null $failure_message
 * @property string|null $rejection_reason
 * @property bool $is_truncated
 * @property Carbon|null $type_checked_at
 * @property int $low_confidence_count
 * @property string|null $tagger_driver
 * @property string|null $tagger_model
 * @property string|null $prompt_version
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $published_at
 * @property array<string, array{width: int, height: int, tiles: list<array{path: string, top: int, height: int}>, card?: string}>|null $images
 * @property-read Website $website
 */
#[Fillable(['website_id', 'url', 'path', 'slug', 'title', 'original_title', 'page_type_id', 'description', 'retake_reason'])]
class Page extends Model
{
    // ──────────────────────────────────────────────
    // 1. Attributes
    // ──────────────────────────────────────────────
    // Status, review, publish and image columns are not fillable: they only change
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
            'type_checked_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'submitted_at' => 'datetime',
            'published_at' => 'datetime',
            'images' => 'array',
            'og_image' => 'array',
            'meta_checked_at' => 'datetime',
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

    // Every published state, oldest first (spec 010). Internal only.
    /** @return HasMany<PageVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(PageVersion::class)->orderBy('number');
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

    // Cut lines an editor fixed on the review screen (spec 007).
    /** @return HasMany<SectionCutEdit, $this> */
    public function cutEdits(): HasMany
    {
        return $this->hasMany(SectionCutEdit::class);
    }

    // Fonts the page uses, with role, weights and uses (spec 006).
    /** @return BelongsToMany<Font, $this> */
    public function fonts(): BelongsToMany
    {
        return $this->belongsToMany(Font::class)->withPivot(['role', 'weights', 'uses', 'file_host', 'is_uncertain']);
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

    // The sections a visitor may see on this page, top to bottom. Uses the
    // loaded relation when present so a presenter does not query again.
    /** @return Collection<int, Section> */
    public function visibleSections(): Collection
    {
        return $this->sections
            ->filter(fn (Section $section) => $section->published_at !== null && ! $section->is_hidden)
            ->values();
    }

    /** @return array{width: int, height: int, tiles: list<array{path: string, top: int, height: int}>, card?: string}|null */
    public function imagesFor(Device $device): ?array
    {
        return $this->images[$device->value] ?? null;
    }

    // "Approved" only lasts while PublishPageJob cuts the public images,
    // 2 to 5 minutes for a tall page. Shown as "Publishing..." so the page
    // does not look stuck. A failed publish keeps the page approved with a
    // failure message, shown as "Publish failed".
    public function isPublishing(): bool
    {
        return $this->status === PageStatus::Approved && $this->failure_message === null;
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->isPublishing() => 'Publishing...',
            $this->status === PageStatus::Approved => 'Publish failed',
            default => $this->status->label(),
        };
    }

    public function statusColor(): string
    {
        return match (true) {
            $this->isPublishing() => 'info',
            $this->status === PageStatus::Approved => 'danger',
            default => $this->status->color(),
        };
    }

    // ──────────────────────────────────────────────
    // 4. Scopes
    // ──────────────────────────────────────────────
    /** @param Builder<Page> $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', PageStatus::Published)->whereNotNull('published_at');
    }

    // What a visitor may see: a published page of a published website.
    // Columns are qualified because browse queries join websites.
    /** @param Builder<Page> $query */
    public function scopePubliclyVisible(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), PageStatus::Published)
            ->whereNotNull($query->qualifyColumn('published_at'))
            ->whereHas('website', fn (Builder $website) => $website->whereNotNull('websites.published_at'));
    }

    /** @param Builder<Page> $query */
    public function scopeInReview(Builder $query): void
    {
        $query->where('status', PageStatus::InReview);
    }
}
