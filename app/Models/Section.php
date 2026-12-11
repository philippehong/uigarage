<?php

/**
 * Section
 *
 * One horizontal block of a page, such as the Stripe pricing table. It is a
 * position on the page's master image: boxes per device in CSS px. Public
 * crops are built from the master when the page is published.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Attributes - fillable, casts
 * 2. Relations  - page, type, styles, keywords, colour buckets
 * 3. Helpers    - box(), devices(), imagePath()
 * 4. Scopes     - publiclyVisible()
 * 5. booted()   - keeps search_text in step with the words
 * ---------------------------------------------------------
 *
 * @see App\Services\Station\StationResultWriter - creates sections
 * @see App\Http\Presenters\SectionPresenter     - the only public view of it
 * @see App\Support\SectionText                  - builds search_text
 */

namespace App\Models;

use App\Enums\Device;
use App\Support\SectionText;
use Carbon\CarbonImmutable;
use Database\Factories\SectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property int $page_id
 * @property int $position
 * @property string $slug
 * @property int $section_type_id
 * @property string|null $type_source null (station), memory, ai or editor (spec 008)
 * @property string|null $title
 * @property string|null $description
 * @property string|null $layout_notes
 * @property array<string, array{x: int, y: int, width: int, height: int}> $boxes
 * @property list<array{hex: string, share: float}>|null $palette
 * @property array<string, mixed>|null $structured_data
 * @property string|null $search_text every word it shows, for text search
 * @property string|null $landmark
 * @property list<string>|null $uncertain_fields
 * @property list<string>|null $low_confidence_fields
 * @property array<string, mixed>|null $ai_suggestions
 * @property list<string>|null $pending_keywords
 * @property array<string, array<string, string>>|null $images
 * @property bool $is_hidden
 * @property string|null $rejection_reason why an editor rejected it (hidden + reason)
 * @property CarbonImmutable|null $published_at
 * @property-read Page $page
 * @property-read SectionType $sectionType
 */
#[Fillable([
    'page_id', 'position', 'slug', 'section_type_id', 'type_source', 'title', 'description', 'layout_notes',
    'boxes', 'palette', 'structured_data', 'landmark', 'uncertain_fields', 'low_confidence_fields',
    'ai_suggestions', 'pending_keywords', 'is_hidden', 'rejection_reason',
])]
class Section extends Model
{
    // Where a section's type came from (spec 008). Station rules leave it
    // null. The AI type check never overrides a type an editor chose,
    // directly or through PageMemory.
    public const TYPE_FROM_MEMORY = 'memory';

    public const TYPE_FROM_AI = 'ai';

    public const TYPE_FROM_EDITOR = 'editor';

    // ──────────────────────────────────────────────
    // 1. Attributes
    // ──────────────────────────────────────────────
    // `images` and `published_at` are left out of fillable: only the
    // publish job writes them.
    /** @use HasFactory<SectionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'boxes' => 'array',
            'palette' => 'array',
            'structured_data' => 'array',
            'uncertain_fields' => 'array',
            'low_confidence_fields' => 'array',
            'ai_suggestions' => 'array',
            'pending_keywords' => 'array',
            'images' => 'array',
            'is_hidden' => 'boolean',
            'published_at' => 'datetime',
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

    /** @return BelongsTo<SectionType, $this> */
    public function sectionType(): BelongsTo
    {
        return $this->belongsTo(SectionType::class);
    }

    /** @return BelongsToMany<Style, $this> */
    public function styles(): BelongsToMany
    {
        return $this->belongsToMany(Style::class);
    }

    /** @return BelongsToMany<Keyword, $this> */
    public function keywords(): BelongsToMany
    {
        return $this->belongsToMany(Keyword::class);
    }

    /** @return BelongsToMany<ColorBucket, $this> */
    public function colorBuckets(): BelongsToMany
    {
        return $this->belongsToMany(ColorBucket::class)->withPivot('role');
    }

    // ──────────────────────────────────────────────
    // 3. Helpers
    // ──────────────────────────────────────────────
    /** @return array{x: int, y: int, width: int, height: int}|null */
    public function box(Device $device): ?array
    {
        return $this->boxes[$device->value] ?? null;
    }

    // Devices this section exists on, in a fixed order (desktop first),
    // so device tabs always appear in the same order.
    /** @return list<Device> */
    public function devices(): array
    {
        return array_values(array_filter(
            Device::cases(),
            fn (Device $device) => isset($this->boxes[$device->value]),
        ));
    }

    public function imagePath(Device $device, string $size): ?string
    {
        return $this->images[$device->value][$size] ?? null;
    }

    // ──────────────────────────────────────────────
    // 4. Scopes
    // ──────────────────────────────────────────────
    // What a visitor may see: published, not hidden by an editor. Every
    // public query starts here.
    /** @param Builder<Section> $query */
    public function scopePubliclyVisible(Builder $query): void
    {
        // Qualified, because hub queries join pages and websites, which have
        // their own published_at column.
        $query->whereNotNull($query->qualifyColumn('published_at'))->where($query->qualifyColumn('is_hidden'), false);
    }

    // ──────────────────────────────────────────────
    // 5. booted()
    // ──────────────────────────────────────────────
    // Every place that writes a section (station result, review edits,
    // the cut editor) saves through the model, so building search_text
    // here keeps it right without each of them knowing about search.
    protected static function booted(): void
    {
        static::saving(function (Section $section) {
            if ($section->search_text === null || $section->isDirty(['title', 'description', 'structured_data'])) {
                $section->search_text = SectionText::build($section);
            }
        });
    }
}
