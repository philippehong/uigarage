<?php

/**
 * PageBrowseFilters
 *
 * Reads the browse filters from the query string, applies them to the
 * page query and builds the filter options with page counts. One choice
 * per category, like the spec 001 hub (spec 002, research R4).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. fromQuery()     - resolve ?industry= &style= &color=
 * 2. isFiltered()    - any filter in the query string
 * 3. baseQuery()     - publicly visible pages, optional page type
 * 4. apply()         - narrow a query by the active filters
 * 5. options()       - values per category with counts, zero hidden
 * 6. typeOptions()   - page types with counts and their clean URLs
 * 7. active()        - the active filters for the page props
 * ---------------------------------------------------------
 *
 * @see App\Http\Controllers\PublicSite\PageBrowseController
 */

namespace App\Services\PublicSite;

use App\Enums\ColorBucketKind;
use App\Models\ColorBucket;
use App\Models\Industry;
use App\Models\Page;
use App\Models\PageType;
use App\Models\Style;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PageBrowseFilters
{
    public ?Industry $industry = null;

    public ?Style $style = null;

    public ?ColorBucket $color = null;

    private bool $hasQueryFilter = false;

    public function __construct(public readonly ?PageType $type) {}

    // ──────────────────────────────────────────────
    // 1. fromQuery()
    // ──────────────────────────────────────────────
    // Values are looked up by slug. An unknown value is dropped, so a stale
    // link shows the unfiltered list instead of an error.
    public static function fromQuery(Request $request, ?PageType $type): self
    {
        $filters = new self($type);
        $slug = fn (string $key): ?string => is_string($request->query($key)) && $request->query($key) !== '' ? (string) $request->query($key) : null;

        $filters->hasQueryFilter = collect(['industry', 'style', 'color'])->contains(fn (string $key) => $slug($key) !== null);
        $filters->industry = ($value = $slug('industry')) ? Industry::query()->where('slug', $value)->first() : null;
        $filters->style = ($value = $slug('style')) ? Style::query()->where('slug', $value)->first() : null;
        $filters->color = ($value = $slug('color'))
            ? ColorBucket::query()->where('kind', ColorBucketKind::Hue)->where('slug', $value)->first()
            : null;

        return $filters;
    }

    // ──────────────────────────────────────────────
    // 2. isFiltered()
    // ──────────────────────────────────────────────
    // Any filter in the URL makes the list noindex, even an unknown one,
    // so search engines never index query-string variants.
    public function isFiltered(): bool
    {
        return $this->hasQueryFilter;
    }

    // ──────────────────────────────────────────────
    // 3. baseQuery()
    // ──────────────────────────────────────────────
    /** @return Builder<Page> */
    public function baseQuery(bool $withType = true): Builder
    {
        return Page::query()
            ->publiclyVisible()
            ->when($withType ? $this->type : null, fn (Builder $query, PageType $type) => $query->where('pages.page_type_id', $type->id));
    }

    // ──────────────────────────────────────────────
    // 4. apply()
    // ──────────────────────────────────────────────
    // A parent industry ("Finance") matches its children too, because
    // websites are tagged with the precise child. A page has a style when
    // its website or one of its visible sections is tagged with it. Colors
    // only exist on sections.
    /**
     * @param  Builder<Page>  $query
     * @return Builder<Page>
     */
    public function apply(Builder $query, ?string $except = null): Builder
    {
        if ($this->industry && $except !== 'industry') {
            $ids = [$this->industry->id, ...$this->industry->children()->pluck('id')->all()];
            $query->whereHas('website', fn (Builder $website) => $website->whereIn('industry_id', $ids));
        }

        if ($this->style && $except !== 'style') {
            $styleId = $this->style->id;
            $query->where(fn (Builder $either) => $either
                ->whereHas('website.styles', fn (Builder $style) => $style->whereKey($styleId))
                ->orWhereHas('sections', fn (Builder $section) => $section->publiclyVisible()
                    ->whereHas('styles', fn (Builder $style) => $style->whereKey($styleId))));
        }

        if ($this->color && $except !== 'color') {
            $colorId = $this->color->id;
            $query->whereHas('sections', fn (Builder $section) => $section->publiclyVisible()
                ->whereHas('colorBuckets', fn (Builder $bucket) => $bucket->whereKey($colorId)));
        }

        return $query;
    }

    // ──────────────────────────────────────────────
    // 5. options()
    // ──────────────────────────────────────────────
    // Each category counts pages with the other filters applied but not
    // its own, so picking "Blue" still shows how many "Green" would give.
    /** @return array<string, list<array<string, mixed>>> */
    public function options(): array
    {
        return [
            'industries' => $this->industryOptions(),
            'styles' => $this->styleOptions(),
            'colors' => $this->colorOptions(),
        ];
    }

    /** @return QueryBuilder the ids of the pages a category counts over */
    private function pageIds(string $except): QueryBuilder
    {
        return $this->apply($this->baseQuery(), except: $except)->select('pages.id')->toBase();
    }

    /** @return list<array<string, mixed>> */
    private function industryOptions(): array
    {
        $counts = DB::table('pages')
            ->join('websites', 'websites.id', '=', 'pages.website_id')
            ->whereIn('pages.id', $this->pageIds('industry'))
            ->whereNotNull('websites.industry_id')
            ->groupBy('websites.industry_id')
            ->selectRaw('websites.industry_id as industry_id, count(distinct pages.id) as total')
            ->pluck('total', 'industry_id');

        return array_values(Industry::query()
            ->with('parent')
            ->whereIn('id', $counts->keys())
            ->orderBy('name')
            ->get()
            ->map(fn (Industry $industry) => [
                'slug' => $industry->slug,
                'name' => $industry->name,
                'group' => $industry->parent?->name,
                'count' => (int) $counts[$industry->id],
            ])->all());
    }

    // Website styles and visible-section styles are unioned per page, so a
    // page tagged both ways is counted once.
    /** @return list<array<string, mixed>> */
    private function styleOptions(): array
    {
        $ids = $this->pageIds('style');
        $fromWebsites = DB::table('pages')
            ->join('style_website', 'style_website.website_id', '=', 'pages.website_id')
            ->whereIn('pages.id', $ids)
            ->select('style_website.style_id', 'pages.id as page_id');
        $fromSections = DB::table('sections')
            ->join('section_style', 'section_style.section_id', '=', 'sections.id')
            ->whereIn('sections.page_id', $ids)
            ->whereNotNull('sections.published_at')
            ->where('sections.is_hidden', false)
            ->select('section_style.style_id', 'sections.page_id');

        $counts = DB::query()
            ->fromSub($fromWebsites->union($fromSections), 'tagged')
            ->groupBy('style_id')
            ->selectRaw('style_id, count(distinct page_id) as total')
            ->pluck('total', 'style_id');

        return array_values(Style::query()
            ->whereIn('id', $counts->keys())
            ->orderBy('name')
            ->get()
            ->map(fn (Style $style) => ['slug' => $style->slug, 'name' => $style->name, 'count' => (int) $counts[$style->id]])
            ->all());
    }

    /** @return list<array<string, mixed>> */
    private function colorOptions(): array
    {
        $counts = DB::table('sections')
            ->join('color_bucket_section', 'color_bucket_section.section_id', '=', 'sections.id')
            ->whereIn('sections.page_id', $this->pageIds('color'))
            ->whereNotNull('sections.published_at')
            ->where('sections.is_hidden', false)
            ->groupBy('color_bucket_section.color_bucket_id')
            ->selectRaw('color_bucket_section.color_bucket_id as bucket_id, count(distinct sections.page_id) as total')
            ->pluck('total', 'bucket_id');

        return array_values(ColorBucket::query()
            ->where('kind', ColorBucketKind::Hue)
            ->whereIn('id', $counts->keys())
            ->orderBy('position')
            ->get()
            ->map(fn (ColorBucket $bucket) => [
                'slug' => $bucket->slug,
                'name' => $bucket->name,
                'swatch' => $bucket->swatch,
                'count' => (int) $counts[$bucket->id],
            ])->all());
    }

    // ──────────────────────────────────────────────
    // 6. typeOptions()
    // ──────────────────────────────────────────────
    // Page types are part of the path (/pages/pricing), so each option is
    // a link that keeps the other filters.
    /** @return list<array{slug: string, name: string, count: int}> */
    public function typeOptions(): array
    {
        $counts = $this->apply($this->baseQuery(withType: false))
            ->whereNotNull('pages.page_type_id')
            ->groupBy('pages.page_type_id')
            ->selectRaw('pages.page_type_id as type_id, count(*) as total')
            ->toBase()
            ->pluck('total', 'type_id');

        return array_values(PageType::query()
            ->whereIn('id', $counts->keys())
            ->orderBy('position')
            ->get()
            ->map(fn (PageType $type) => ['slug' => $type->slug, 'name' => $type->name, 'count' => (int) $counts[$type->id]])
            ->all());
    }

    // ──────────────────────────────────────────────
    // 7. active()
    // ──────────────────────────────────────────────
    /** @return array{industry: array{slug: string, name: string}|null, style: array{slug: string, name: string}|null, color: array{slug: string, name: string}|null, type: array{slug: string, name: string}|null} */
    public function active(): array
    {
        return [
            'industry' => $this->industry ? ['slug' => $this->industry->slug, 'name' => $this->industry->name] : null,
            'style' => $this->style ? ['slug' => $this->style->slug, 'name' => $this->style->name] : null,
            'color' => $this->color ? ['slug' => $this->color->slug, 'name' => $this->color->name] : null,
            'type' => $this->type ? ['slug' => $this->type->slug, 'name' => $this->type->name] : null,
        ];
    }
}
