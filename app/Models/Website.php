<?php

/**
 * Website
 *
 * One brand or product in the library, such as stripe.com.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Attributes        - fillable, casts
 * 2. Relations         - pages, industries, styles, claiming station, style guide
 * 3. queueFromDomain() - how editors add a website (clean domain, slug, name)
 * 4. Scopes            - published()
 * ---------------------------------------------------------
 *
 * @see App\Support\DomainNormaliser - cleans what the editor typed
 * @see App\Support\SlugAllocator    - finds a free slug
 */

namespace App\Models;

use App\Enums\WebsiteStatus;
use App\Support\DomainNormaliser;
use App\Support\SlugAllocator;
use Carbon\CarbonImmutable;
use Database\Factories\WebsiteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string $domain
 * @property int|null $industry_id
 * @property int|null $secondary_industry_id
 * @property string|null $description
 * @property array{fields?: list<string>, driver?: string|null, notes?: string|null}|null $autofill what auto-fill filled in
 * @property CarbonImmutable|null $autofilled_at
 * @property string|null $icon_path
 * @property CarbonImmutable|null $icon_checked_at
 * @property WebsiteStatus $status
 * @property int|null $claimed_by_station_id
 * @property CarbonImmutable|null $claimed_at
 * @property CarbonImmutable|null $published_at
 * @property array<string, mixed>|null $style_guide_edits editors' fixes to the style guide (StyleGuideEdits)
 */
#[Fillable(['name', 'slug', 'domain', 'industry_id', 'secondary_industry_id', 'description'])]
class Website extends Model
{
    // ──────────────────────────────────────────────
    // 1. Attributes
    // ──────────────────────────────────────────────
    // Status and claim columns are not fillable: only the pipeline code
    // moves a website through its states.
    /** @use HasFactory<WebsiteFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => 'queued',
    ];

    protected function casts(): array
    {
        return [
            'status' => WebsiteStatus::class,
            'find_new_pages' => 'boolean',
            'claimed_at' => 'datetime',
            'published_at' => 'datetime',
            'icon_checked_at' => 'datetime',
            'autofill' => 'array',
            'autofilled_at' => 'datetime',
            'style_guide_edits' => 'array',
        ];
    }

    // ──────────────────────────────────────────────
    // 2. Relations
    // ──────────────────────────────────────────────
    /** @return HasMany<Page, $this> */
    public function pages(): HasMany
    {
        return $this->hasMany(Page::class);
    }

    /** @return BelongsTo<Industry, $this> */
    public function industry(): BelongsTo
    {
        return $this->belongsTo(Industry::class);
    }

    /** @return BelongsTo<Industry, $this> */
    public function secondaryIndustry(): BelongsTo
    {
        return $this->belongsTo(Industry::class, 'secondary_industry_id');
    }

    /** @return BelongsToMany<Style, $this> */
    public function styles(): BelongsToMany
    {
        return $this->belongsToMany(Style::class);
    }

    /** @return BelongsTo<Station, $this> */
    public function claimedBy(): BelongsTo
    {
        return $this->belongsTo(Station::class, 'claimed_by_station_id');
    }

    // Built from the site's published pages (spec 006). Missing until the
    // first page is published, and removed when the last one goes.
    /** @return HasOne<WebsiteStyleGuide, $this> */
    public function styleGuide(): HasOne
    {
        return $this->hasOne(WebsiteStyleGuide::class);
    }

    // ──────────────────────────────────────────────
    // 3. queueFromDomain()
    // ──────────────────────────────────────────────
    // "https://www.Linear.app/" becomes domain "linear.app", name "Linear"
    // and slug "linear". The caller checks the domain is not taken yet.
    public static function queueFromDomain(string $input, ?string $name = null): self
    {
        $domain = DomainNormaliser::normalise($input);
        $name = $name !== null && trim($name) !== '' ? trim($name) : self::nameFromDomain($domain);

        return self::create([
            'domain' => $domain,
            'name' => $name,
            'slug' => SlugAllocator::forWebsite($name),
        ]);
    }

    // The brand is usually the first label of the domain: "linear.app"
    // gives "Linear". Editors can rename it later.
    public static function nameFromDomain(string $domain): string
    {
        return Str::headline(Str::before($domain, '.'));
    }

    // ──────────────────────────────────────────────
    // 4. Scopes
    // ──────────────────────────────────────────────
    /** @param Builder<Website> $query */
    public function scopePublished(Builder $query): void
    {
        $query->whereNotNull('published_at');
    }
}
