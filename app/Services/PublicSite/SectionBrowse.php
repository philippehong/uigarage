<?php

/**
 * SectionBrowse
 *
 * The section list behind /sections and /sections/{type}: the same
 * filters as the Pages and Sites lists (BrowseFilters), applied to single
 * sections. Page-level filters (page type, industry, font, site) pick the
 * pages; section-level filters (section type, color, keyword, style) and
 * the word search apply to each section itself, so "Hero + Blue" lists
 * blue heroes, not every hero on a page that has something blue.
 * Counts in the filter menus count sections.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __construct()  - the filters and the device the cards show
 * 2. query()        - public sections matching every filter, one may be left out
 * 3. options()      - values per category with section counts
 *    typeOptions()  - page types with section counts
 * 4. Counters       - one grouped count per category
 * ---------------------------------------------------------
 *
 * @see App\Services\PublicSite\BrowseFilters
 * @see App\Http\Controllers\PublicSite\SectionTypeController
 */

namespace App\Services\PublicSite;

use App\Enums\ColorBucketKind;
use App\Enums\Device;
use App\Models\ColorBucket;
use App\Models\Font;
use App\Models\Industry;
use App\Models\PageType;
use App\Models\Section;
use App\Models\SectionType;
use App\Models\Style;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SectionBrowse
{
    // Categories that describe a section, not its page. BrowseFilters
    // leaves them (and the search) out when it picks the pages.
    private const SECTION_LEVEL = ['section', 'color', 'keyword', 'style', 'search'];

    // ──────────────────────────────────────────────
    // 1. __construct()
    // ──────────────────────────────────────────────
    public function __construct(
        public readonly BrowseFilters $filters,
        public readonly Device $device = Device::Desktop,
    ) {}

    // ──────────────────────────────────────────────
    // 2. query()
    // ──────────────────────────────────────────────
    // Only sections captured on the chosen device are listed, because a
    // card without an image for that device would be empty. `$except`
    // leaves one category out, for that category's own counts.
    /** @return Builder<Section> */
    public function query(?string $except = null): Builder
    {
        $filters = $this->filters;
        $pageSkip = $except === null ? self::SECTION_LEVEL : [...self::SECTION_LEVEL, $except];
        $pageIds = $filters->apply($filters->baseQuery(), except: $pageSkip)->select('pages.id')->toBase();

        $query = Section::query()
            ->publiclyVisible()
            ->whereIn('sections.page_id', $pageIds)
            ->whereNotNull("sections.boxes->{$this->device->value}");

        if ($filters->sectionTypes->isNotEmpty() && $except !== 'section') {
            $query->whereIn('sections.section_type_id', $filters->sectionTypes->modelKeys());
        }

        if ($filters->colors->isNotEmpty() && $except !== 'color') {
            $colorIds = $filters->colors->modelKeys();
            $query->whereHas('colorBuckets', fn (Builder $bucket) => $bucket->whereIn('color_buckets.id', $colorIds));
        }

        if ($filters->keywords->isNotEmpty() && $except !== 'keyword') {
            $keywordIds = $filters->keywords->modelKeys();
            $query->whereHas('keywords', fn (Builder $keyword) => $keyword->whereIn('keywords.id', $keywordIds));
        }

        // Like on /pages, a style can be on the section or on its website.
        if ($filters->styles->isNotEmpty() && $except !== 'style') {
            $styleIds = $filters->styles->modelKeys();
            $query->where(fn (Builder $either) => $either
                ->whereHas('styles', fn (Builder $style) => $style->whereIn('styles.id', $styleIds))
                ->orWhereHas('page.website.styles', fn (Builder $style) => $style->whereIn('styles.id', $styleIds)));
        }

        // The words must all be in this one section's visible text.
        if ($filters->search !== null) {
            $words = SectionTextSearch::words($filters->search);
            $words === [] ? $query->whereRaw('1 = 0') : SectionTextSearch::whereSections($query, $words);
        }

        return $query;
    }

    // ──────────────────────────────────────────────
    // 3. options()
    // ──────────────────────────────────────────────
    // Same keys as BrowseFilters::options(), so the filter bar reads both.
    /** @return array<string, list<array<string, mixed>>> */
    public function options(): array
    {
        return [
            'industries' => $this->industryOptions(),
            'styles' => $this->styleOptions(),
            'colors' => $this->colorOptions(),
            'fonts' => $this->fontOptions(),
            'sections' => $this->sectionOptions(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function typeOptions(): array
    {
        $counts = $this->countBy('type', fn (QueryBuilder $q) => $q
            ->join('pages', 'pages.id', '=', 'sections.page_id')
            ->whereNotNull('pages.page_type_id'), 'pages.page_type_id');

        return $this->present(PageType::query()->whereIn('id', $counts->keys())->orderBy('position')->get(), $counts);
    }

    // ──────────────────────────────────────────────
    // 4. Counters
    // ──────────────────────────────────────────────
    // Each counts distinct sections with every other filter on and its
    // own off, so picking "Blue" still shows what "Green" would add.
    /**
     * @param  callable(QueryBuilder): QueryBuilder  $join
     * @param  literal-string  $groupColumn  a fixed column name, never user input
     * @return Collection<int|string, int>
     */
    private function countBy(string $except, callable $join, string $groupColumn): Collection
    {
        $ids = $this->query($except)->select('sections.id')->toBase();
        $query = $join(DB::table('sections')->whereIn('sections.id', $ids));

        return $query
            ->groupBy($groupColumn)
            ->selectRaw("{$groupColumn} as group_key, count(distinct sections.id) as total")
            ->pluck('total', 'group_key')
            ->map(fn ($total) => (int) $total);
    }

    /**
     * @param  iterable<int, Model>  $models
     * @param  Collection<int|string, int>  $counts
     * @param  (callable(Model): array<string, mixed>)|null  $extra
     * @return list<array<string, mixed>>
     */
    private function present(iterable $models, Collection $counts, ?callable $extra = null): array
    {
        $options = [];
        foreach ($models as $model) {
            $options[] = [
                'slug' => (string) $model->getAttribute('slug'),
                'name' => (string) $model->getAttribute('name'),
                'count' => $counts[$model->getKey()] ?? 0,
                ...($extra ? $extra($model) : []),
            ];
        }

        return $options;
    }

    /** @return list<array<string, mixed>> */
    private function sectionOptions(): array
    {
        $counts = $this->countBy('section', fn (QueryBuilder $q) => $q, 'sections.section_type_id');
        $types = SectionType::query()->with('group')->whereIn('id', $counts->keys())->get()
            ->sortBy([fn (SectionType $a, SectionType $b) => strcmp((string) $a->group?->name, (string) $b->group?->name), ['name', 'asc']]);

        return $this->present($types, $counts, fn ($type) => ['group' => $type instanceof SectionType ? $type->group?->name : null]);
    }

    /** @return list<array<string, mixed>> */
    private function industryOptions(): array
    {
        $counts = $this->countBy('industry', fn (QueryBuilder $q) => $q
            ->join('pages', 'pages.id', '=', 'sections.page_id')
            ->join('websites', 'websites.id', '=', 'pages.website_id')
            ->whereNotNull('websites.industry_id'), 'websites.industry_id');
        $industries = Industry::query()->with('parent')->whereIn('id', $counts->keys())->orderBy('name')->get();

        return $this->present($industries, $counts, fn ($industry) => ['group' => $industry instanceof Industry ? $industry->parent?->name : null]);
    }

    // A section tagged with a style both ways (itself and its website)
    // counts once, so the two sources are unioned before counting.
    /** @return list<array<string, mixed>> */
    private function styleOptions(): array
    {
        $ids = $this->query('style')->select('sections.id')->toBase();
        $fromSections = DB::table('section_style')
            ->whereIn('section_style.section_id', $ids)
            ->select('section_style.style_id', 'section_style.section_id');
        $fromWebsites = DB::table('sections')
            ->join('pages', 'pages.id', '=', 'sections.page_id')
            ->join('style_website', 'style_website.website_id', '=', 'pages.website_id')
            ->whereIn('sections.id', $ids)
            ->select('style_website.style_id', 'sections.id as section_id');

        $counts = DB::query()
            ->fromSub($fromSections->union($fromWebsites), 'tagged')
            ->groupBy('style_id')
            ->selectRaw('style_id, count(distinct section_id) as total')
            ->pluck('total', 'style_id')
            ->map(fn ($total) => (int) $total);

        // Grouped like the /pages filter: Mood, Era and movement, Technique, Layout.
        $styles = Style::inFilterOrder(Style::query()->whereIn('id', $counts->keys())->get());

        return $this->present($styles, $counts, fn ($style) => ['group' => $style instanceof Style ? $style->groupLabel() : null]);
    }

    /** @return list<array<string, mixed>> */
    private function colorOptions(): array
    {
        $counts = $this->countBy('color', fn (QueryBuilder $q) => $q
            ->join('color_bucket_section', 'color_bucket_section.section_id', '=', 'sections.id'), 'color_bucket_section.color_bucket_id');
        $colors = ColorBucket::query()->where('kind', ColorBucketKind::Hue)->whereIn('id', $counts->keys())->orderBy('position')->get();

        return $this->present($colors, $counts, fn ($bucket) => ['swatch' => $bucket instanceof ColorBucket ? $bucket->swatch : null]);
    }

    // Fonts are stored per page. As on /pages, a system font only counts
    // for a page that has no other font.
    /** @return list<array<string, mixed>> */
    private function fontOptions(): array
    {
        $withRealFont = DB::table('font_page')
            ->join('fonts as real_fonts', 'real_fonts.id', '=', 'font_page.font_id')
            ->where('real_fonts.is_system', false)
            ->select('font_page.page_id');

        $counts = $this->countBy('font', fn (QueryBuilder $q) => $q
            ->join('font_page', 'font_page.page_id', '=', 'sections.page_id')
            ->join('fonts', 'fonts.id', '=', 'font_page.font_id')
            ->where(fn (QueryBuilder $either) => $either
                ->where('fonts.is_system', false)
                ->orWhereNotIn('font_page.page_id', $withRealFont)), 'font_page.font_id');

        $order = array_flip(array_keys(Font::SOURCE_LABELS));
        $fonts = Font::query()->whereIn('id', $counts->keys())->get()
            ->sortBy([fn (Font $a, Font $b) => ($order[$a->source] ?? 99) <=> ($order[$b->source] ?? 99), ['name', 'asc']]);

        return $this->present($fonts, $counts, fn ($font) => ['group' => $font instanceof Font ? (Font::SOURCE_LABELS[$font->source] ?? 'Other') : null]);
    }
}
