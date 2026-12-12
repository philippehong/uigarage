<?php

/**
 * BrowseFilters
 *
 * Reads the browse filters from the query string, applies them to the
 * page query and builds the filter options with counts. Used by the
 * Pages list (counts pages) and the Sites list (counts websites).
 *
 * Every category takes several values (spec 004): ?industry=fintech,saas.
 * The global search (spec 005) adds website, section type and keyword
 * categories, and widens the page search to the words in screenshots.
 * Spec 006 adds fonts: a page has a font when its capture found it.
 * Values in one category are OR (Fintech or SaaS), categories are AND
 * (Fintech or SaaS, and Blue). Laravel comparison: one whereIn per
 * category, chained with where.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. fromQuery()     - resolve ?type= &industry= &style= &color= &font= &site=
 *                      &section= &keyword= &q=
 * 2. isFiltered()    - any filter or search in the query string
 * 3. baseQuery()     - publicly visible pages
 * 4. apply()         - narrow a page query by the active filters
 *    applySearch()   - the ?q= words, on websites or also on screenshots
 * 5. options()       - values per category with counts, zero hidden
 *    searchOptions() - every category, for the search dialog
 * 6. typeOptions()   - page types with counts
 * 7. active()        - the active filters for the page props
 * 8. slugs()         - "a,b" or a[]=a&a[]=b to a clean list
 * ---------------------------------------------------------
 *
 * @see App\Http\Controllers\PublicSite\PageBrowseController
 * @see App\Http\Controllers\PublicSite\SiteBrowseController
 */

namespace App\Services\PublicSite;

use App\Enums\ColorBucketKind;
use App\Enums\KeywordStatus;
use App\Models\ColorBucket;
use App\Models\Font;
use App\Models\Industry;
use App\Models\Keyword;
use App\Models\Page;
use App\Models\PageType;
use App\Models\SectionType;
use App\Models\Style;
use App\Models\Website;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class BrowseFilters
{
    // What the counts count. Pages count each page, Sites count each
    // website once, however many of its pages match.
    public const COUNT_PAGES = 'pages.id';

    public const COUNT_SITES = 'pages.website_id';

    // A guard against absurd URLs: nobody picks 20 colours on purpose.
    private const MAX_VALUES = 20;

    /** @var Collection<int, PageType> */
    public Collection $types;

    /** @var Collection<int, Industry> */
    public Collection $industries;

    /** @var Collection<int, Style> */
    public Collection $styles;

    /** @var Collection<int, ColorBucket> */
    public Collection $colors;

    /** @var Collection<int, Font> */
    public Collection $fonts;

    /** @var Collection<int, Website> */
    public Collection $websites;

    /** @var Collection<int, SectionType> */
    public Collection $sectionTypes;

    /** @var Collection<int, Keyword> */
    public Collection $keywords;

    public ?string $search = null;

    private bool $hasQueryFilter = false;

    public function __construct(public readonly string $countBy = self::COUNT_PAGES)
    {
        if (! in_array($countBy, [self::COUNT_PAGES, self::COUNT_SITES], true)) {
            throw new InvalidArgumentException("Unknown browse count: {$countBy}");
        }

        $this->types = new Collection;
        $this->industries = new Collection;
        $this->styles = new Collection;
        $this->colors = new Collection;
        $this->fonts = new Collection;
        $this->websites = new Collection;
        $this->sectionTypes = new Collection;
        $this->keywords = new Collection;
    }

    // ──────────────────────────────────────────────
    // 1. fromQuery()
    // ──────────────────────────────────────────────
    // Values are looked up by slug. Unknown values are dropped, so a stale
    // link shows a wider list instead of an error. A page type in the path
    // (/pages/pricing) is a type like any other, but does not count as a
    // query filter: /pages/pricing is a real landing page.
    public static function fromQuery(Request $request, ?PageType $pathType = null, string $countBy = self::COUNT_PAGES): self
    {
        $filters = new self($countBy);
        $wanted = collect(['type', 'industry', 'style', 'color', 'font', 'site', 'section', 'keyword'])->mapWithKeys(fn (string $key) => [$key => self::slugs($request->query($key))]);
        $search = trim((string) (is_string($request->query('q')) ? $request->query('q') : ''));

        $filters->search = $search !== '' ? Str::limit($search, 100, '') : null;
        $filters->hasQueryFilter = $wanted->contains(fn (array $slugs) => $slugs !== []) || $filters->search !== null;

        $filters->types = PageType::query()->whereIn('slug', $wanted['type'])->orderBy('position')->get();
        if ($pathType && ! $filters->types->contains($pathType)) {
            $filters->types->prepend($pathType);
        }
        $filters->industries = Industry::query()->whereIn('slug', $wanted['industry'])->orderBy('name')->get();
        $filters->styles = Style::query()->whereIn('slug', $wanted['style'])->orderBy('name')->get();
        $filters->colors = ColorBucket::query()->where('kind', ColorBucketKind::Hue)->whereIn('slug', $wanted['color'])->orderBy('position')->get();
        $filters->fonts = Font::query()->whereIn('slug', $wanted['font'])->orderBy('name')->get();

        // Only published websites and approved keywords can be picked, so
        // a URL cannot reveal a site that is still in review.
        $filters->websites = Website::query()->published()->whereIn('slug', $wanted['site'])->orderBy('name')->get();
        $filters->sectionTypes = SectionType::query()->whereIn('slug', $wanted['section'])->orderBy('name')->get();
        $filters->keywords = Keyword::query()->where('status', KeywordStatus::Approved)->whereIn('slug', $wanted['keyword'])->orderBy('name')->get();

        return $filters;
    }

    // ──────────────────────────────────────────────
    // 1b. pin()
    // ──────────────────────────────────────────────
    // An industry, style or section type taken from the path
    // (/industries/fintech, /styles/minimal, /sections/hero, spec 011) counts as picked but not as a query
    // filter, so the landing page itself stays indexable.
    public function pin(Industry|Style|SectionType $term): self
    {
        if ($term instanceof SectionType && ! $this->sectionTypes->contains($term)) {
            $this->sectionTypes->prepend($term);
        }
        if ($term instanceof Industry && ! $this->industries->contains($term)) {
            $this->industries->prepend($term);
        }
        if ($term instanceof Style && ! $this->styles->contains($term)) {
            $this->styles->prepend($term);
        }

        return $this;
    }

    // ──────────────────────────────────────────────
    // 2. isFiltered()
    // ──────────────────────────────────────────────
    // Any filter or search in the URL makes the list noindex, even an
    // unknown value, so search engines never index query-string variants.
    public function isFiltered(): bool
    {
        return $this->hasQueryFilter;
    }

    // ──────────────────────────────────────────────
    // 3. baseQuery()
    // ──────────────────────────────────────────────
    /** @return Builder<Page> */
    public function baseQuery(): Builder
    {
        return Page::query()->publiclyVisible();
    }

    // ──────────────────────────────────────────────
    // 4. apply()
    // ──────────────────────────────────────────────
    // A parent industry ("Finance") matches its children too, because
    // websites are tagged with the precise child. A page has a style when
    // its website or one of its visible sections is tagged with it. Colors
    // only exist on sections. The search is applySearch(). `$except` leaves one category out,
    // for that category's own counts. The Sections list (SectionBrowse)
    // passes a list: it applies the section-level categories and the
    // search to the sections themselves, so they are left out here.
    /**
     * @param  Builder<Page>  $query
     * @param  string|list<string>|null  $except
     * @return Builder<Page>
     */
    public function apply(Builder $query, string|array|null $except = null): Builder
    {
        $skip = is_array($except) ? $except : [$except];

        if ($this->types->isNotEmpty() && ! in_array('type', $skip, true)) {
            $query->whereIn('pages.page_type_id', $this->types->modelKeys());
        }

        if ($this->industries->isNotEmpty() && ! in_array('industry', $skip, true)) {
            $ids = Industry::query()->whereIn('parent_id', $this->industries->modelKeys())->pluck('id')
                ->merge($this->industries->modelKeys())->unique()->values()->all();
            $query->whereHas('website', fn (Builder $website) => $website->whereIn('industry_id', $ids));
        }

        if ($this->styles->isNotEmpty() && ! in_array('style', $skip, true)) {
            $styleIds = $this->styles->modelKeys();
            $query->where(fn (Builder $either) => $either
                ->whereHas('website.styles', fn (Builder $style) => $style->whereIn('styles.id', $styleIds))
                ->orWhereHas('sections', fn (Builder $section) => $section->publiclyVisible()
                    ->whereHas('styles', fn (Builder $style) => $style->whereIn('styles.id', $styleIds))));
        }

        if ($this->colors->isNotEmpty() && ! in_array('color', $skip, true)) {
            $colorIds = $this->colors->modelKeys();
            $query->whereHas('sections', fn (Builder $section) => $section->publiclyVisible()
                ->whereHas('colorBuckets', fn (Builder $bucket) => $bucket->whereIn('color_buckets.id', $colorIds)));
        }

        // Fonts are stored per page by the capture (spec 006).
        if ($this->fonts->isNotEmpty() && ! in_array('font', $skip, true)) {
            $fontIds = $this->fonts->modelKeys();
            $query->whereHas('fonts', fn (Builder $font) => $font->whereIn('fonts.id', $fontIds));
        }

        if ($this->websites->isNotEmpty() && ! in_array('site', $skip, true)) {
            $query->whereIn('pages.website_id', $this->websites->modelKeys());
        }

        // Section types and keywords live on sections, so a page matches
        // when one of its visible sections has them.
        if ($this->sectionTypes->isNotEmpty() && ! in_array('section', $skip, true)) {
            $typeIds = $this->sectionTypes->modelKeys();
            $query->whereHas('sections', fn (Builder $section) => $section->publiclyVisible()
                ->whereIn('sections.section_type_id', $typeIds));
        }

        if ($this->keywords->isNotEmpty() && ! in_array('keyword', $skip, true)) {
            $keywordIds = $this->keywords->modelKeys();
            $query->whereHas('sections', fn (Builder $section) => $section->publiclyVisible()
                ->whereHas('keywords', fn (Builder $keyword) => $keyword->whereIn('keywords.id', $keywordIds)));
        }

        if ($this->search !== null && ! in_array('search', $skip, true)) {
            $this->applySearch($query, $this->search);
        }

        return $query;
    }

    // The search on /sites looks at the website only. On /pages it reads
    // what a visitor can see: the words in the screenshots (every word in
    // one visible section, spec 006 US3) or the page's own title. The
    // website's name, description and industry are left out there, so a
    // site whose description says "pricing" does not bring along every
    // one of its pages with nothing on them to show why (2026-12-12 audit).
    /**
     * @param  Builder<Page>  $query
     * @return Builder<Page>
     */
    public function applySearch(Builder $query, string $search): Builder
    {
        if ($this->countBy === self::COUNT_SITES) {
            // % and _ are wildcards in LIKE, so a search for "50%" must
            // escape them to mean the characters themselves.
            $like = '%'.addcslashes($search, '%_\\').'%';

            return $query->whereHas('website', fn (Builder $website) => $website->where(fn (Builder $any) => $any
                ->where('websites.name', 'like', $like)
                ->orWhere('websites.domain', 'like', $like)
                ->orWhere('websites.description', 'like', $like)
                ->orWhereHas('industry', fn (Builder $industry) => $industry->where('name', 'like', $like))));
        }

        $words = SectionTextSearch::words($search);

        // Nothing searchable left ("!!!"): no page can say it.
        if ($words === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(fn (Builder $either) => $either
            ->where(fn (Builder $page) => SectionTextSearch::wherePageText($page, $words))
            ->orWhereHas('sections', fn (Builder $section) => SectionTextSearch::whereSections($section->publiclyVisible(), $words)));
    }

    // ──────────────────────────────────────────────
    // 5. options()
    // ──────────────────────────────────────────────
    // Each category counts with the other filters applied but not its own,
    // so picking "Blue" still shows how many "Green" would add.
    /** @return array<string, list<array<string, mixed>>> */
    public function options(): array
    {
        return [
            'industries' => $this->industryOptions(),
            'styles' => $this->styleOptions(),
            'colors' => $this->colorOptions(),
            'fonts' => $this->fontOptions(),
            // Grouped by parent ("Selling", "Content") for the bar's menu,
            // which starts a new heading whenever the group changes.
            'sections' => $this->groupedSectionOptions(),
        ];
    }

    // Section types sorted by group, then name.
    /** @return list<array<string, mixed>> */
    private function groupedSectionOptions(): array
    {
        $options = $this->sectionOptions();
        usort($options, fn (array $a, array $b) => strcmp((string) $a['group'], (string) $b['group']) ?: strcmp($a['name'], $b['name']));

        return $options;
    }

    // Every category the search dialog offers, each counted like the
    // filter bar does (other filters on, its own off). Industries also
    // get their parents, with the children's counts added up, because a
    // parent ("Fintech and finance") is a valid filter of its own.
    /** @return array<string, list<array<string, mixed>>> */
    public function searchOptions(): array
    {
        return [
            'site' => $this->siteOptions(),
            'section' => $this->sectionOptions(),
            'type' => $this->typeOptions(),
            'industry' => $this->withParentIndustries($this->industryOptions()),
            'color' => $this->colorOptions(),
            'style' => $this->styleOptions(),
            'font' => $this->fontOptions(),
            'keyword' => $this->keywordOptions(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function siteOptions(): array
    {
        $counts = DB::table('pages')
            ->whereIn('pages.id', $this->pageIds('site'))
            ->groupBy('pages.website_id')
            ->selectRaw('pages.website_id as website_id, '.$this->countSql().' as total')
            ->pluck('total', 'website_id');

        return array_values(Website::query()
            ->whereIn('id', $counts->keys())
            ->orderBy('name')
            ->get()
            ->map(fn (Website $website) => [
                'slug' => $website->slug,
                'name' => $website->name,
                'group' => $website->domain,
                'count' => (int) $counts[$website->id],
            ])->all());
    }

    /** @return list<array<string, mixed>> */
    private function sectionOptions(): array
    {
        $counts = DB::table('sections')
            ->join('pages', 'pages.id', '=', 'sections.page_id')
            ->whereIn('sections.page_id', $this->pageIds('section'))
            ->whereNotNull('sections.published_at')
            ->where('sections.is_hidden', false)
            ->groupBy('sections.section_type_id')
            ->selectRaw('sections.section_type_id as type_id, '.$this->countSql().' as total')
            ->pluck('total', 'type_id');

        return array_values(SectionType::query()
            ->with('group')
            ->whereIn('id', $counts->keys())
            ->orderBy('name')
            ->get()
            ->map(fn (SectionType $type) => [
                'slug' => $type->slug,
                'name' => $type->name,
                'group' => $type->group?->name,
                'count' => (int) $counts[$type->id],
            ])->all());
    }

    /** @return list<array<string, mixed>> */
    private function keywordOptions(): array
    {
        $counts = DB::table('sections')
            ->join('pages', 'pages.id', '=', 'sections.page_id')
            ->join('keyword_section', 'keyword_section.section_id', '=', 'sections.id')
            ->whereIn('sections.page_id', $this->pageIds('keyword'))
            ->whereNotNull('sections.published_at')
            ->where('sections.is_hidden', false)
            ->groupBy('keyword_section.keyword_id')
            ->selectRaw('keyword_section.keyword_id as keyword_id, '.$this->countSql().' as total')
            ->pluck('total', 'keyword_id');

        return array_values(Keyword::query()
            ->where('status', KeywordStatus::Approved)
            ->whereIn('id', $counts->keys())
            ->orderBy('name')
            ->get()
            ->map(fn (Keyword $keyword) => ['slug' => $keyword->slug, 'name' => $keyword->name, 'count' => (int) $counts[$keyword->id]])
            ->all());
    }

    /**
     * @param  list<array<string, mixed>>  $children
     * @return list<array<string, mixed>>
     */
    private function withParentIndustries(array $children): array
    {
        $totals = [];
        foreach ($children as $child) {
            if ($child['group'] !== null) {
                $totals[$child['group']] = ($totals[$child['group']] ?? 0) + $child['count'];
            }
        }

        $parents = Industry::query()->whereNull('parent_id')->whereIn('name', array_keys($totals))->orderBy('name')->get()
            ->map(fn (Industry $parent) => ['slug' => $parent->slug, 'name' => $parent->name, 'group' => null, 'parent' => true, 'count' => $totals[$parent->name]])
            ->all();

        // A parent tagged directly is already in the list with its own count.
        $listed = array_column($children, 'slug');

        // array_merge renumbers the keys array_filter leaves gaps in.
        return array_merge(
            array_filter($parents, fn (array $parent) => ! in_array($parent['slug'], $listed, true)),
            $children,
        );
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
            ->selectRaw('websites.industry_id as industry_id, '.$this->countSql().' as total')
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

    // Website styles and visible-section styles are unioned per subject
    // (page or website), so something tagged both ways counts once.
    /** @return list<array<string, mixed>> */
    private function styleOptions(): array
    {
        $ids = $this->pageIds('style');
        $fromWebsites = DB::table('pages')
            ->join('style_website', 'style_website.website_id', '=', 'pages.website_id')
            ->whereIn('pages.id', $ids)
            ->select('style_website.style_id', "{$this->countBy} as subject");
        $fromSections = DB::table('sections')
            ->join('pages', 'pages.id', '=', 'sections.page_id')
            ->join('section_style', 'section_style.section_id', '=', 'sections.id')
            ->whereIn('sections.page_id', $ids)
            ->whereNotNull('sections.published_at')
            ->where('sections.is_hidden', false)
            ->select('section_style.style_id', "{$this->countBy} as subject");

        $counts = DB::query()
            ->fromSub($fromWebsites->union($fromSections), 'tagged')
            ->groupBy('style_id')
            ->selectRaw('style_id, count(distinct subject) as total')
            ->pluck('total', 'style_id');

        // Grouped (Mood, Era and movement, Technique, Layout) so the menu
        // shows four short lists instead of one long one.
        return array_values(Style::inFilterOrder(Style::query()->whereIn('id', $counts->keys())->get())
            ->map(fn (Style $style) => [
                'slug' => $style->slug,
                'name' => $style->name,
                'count' => (int) $counts[$style->id],
                'group' => $style->groupLabel(),
            ])
            ->all());
    }

    /** @return list<array<string, mixed>> */
    private function colorOptions(): array
    {
        $counts = DB::table('sections')
            ->join('pages', 'pages.id', '=', 'sections.page_id')
            ->join('color_bucket_section', 'color_bucket_section.section_id', '=', 'sections.id')
            ->whereIn('sections.page_id', $this->pageIds('color'))
            ->whereNotNull('sections.published_at')
            ->where('sections.is_hidden', false)
            ->groupBy('color_bucket_section.color_bucket_id')
            ->selectRaw('color_bucket_section.color_bucket_id as bucket_id, '.$this->countSql().' as total')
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

    // System fonts (Arial, -apple-system) say little about a design, so a
    // page counts for one only when it has no other font: that page really
    // is set in a system font. The group is the font's source, so the menu
    // reads "Google Fonts", "Self-hosted" and so on.
    /** @return list<array<string, mixed>> */
    private function fontOptions(): array
    {
        $withRealFont = DB::table('font_page')
            ->join('fonts as real_fonts', 'real_fonts.id', '=', 'font_page.font_id')
            ->where('real_fonts.is_system', false)
            ->select('font_page.page_id');

        $counts = DB::table('font_page')
            ->join('pages', 'pages.id', '=', 'font_page.page_id')
            ->join('fonts', 'fonts.id', '=', 'font_page.font_id')
            ->whereIn('font_page.page_id', $this->pageIds('font'))
            ->where(fn (QueryBuilder $either) => $either
                ->where('fonts.is_system', false)
                ->orWhereNotIn('font_page.page_id', $withRealFont))
            ->groupBy('font_page.font_id')
            ->selectRaw('font_page.font_id as font_id, '.$this->countSql().' as total')
            ->pluck('total', 'font_id');

        // Sorted by source, then name, so the menu shows each source once.
        // Font menu groups follow Font::SOURCE_LABELS order (spec 006 US2).
        $order = array_flip(array_keys(Font::SOURCE_LABELS));

        return array_values(Font::query()
            ->whereIn('id', $counts->keys())
            ->get()
            ->sortBy([fn (Font $a, Font $b) => ($order[$a->source] ?? 99) <=> ($order[$b->source] ?? 99), ['name', 'asc']])
            ->map(fn (Font $font) => [
                'slug' => $font->slug,
                'name' => $font->name,
                'group' => Font::SOURCE_LABELS[$font->source] ?? 'Other',
                'count' => (int) $counts[$font->id],
            ])->all());
    }

    // ──────────────────────────────────────────────
    // 6. typeOptions()
    // ──────────────────────────────────────────────
    /** @return list<array{slug: string, name: string, count: int}> */
    public function typeOptions(): array
    {
        $counts = DB::table('pages')
            ->whereIn('pages.id', $this->pageIds('type'))
            ->whereNotNull('pages.page_type_id')
            ->groupBy('pages.page_type_id')
            ->selectRaw('pages.page_type_id as type_id, '.$this->countSql().' as total')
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
    /** @return array<string, list<array{slug: string, name: string}>> */
    public function active(): array
    {
        // Plain loop instead of map(): the collections hold different
        // models, which a typed map() callback cannot describe.
        $pick = function (Collection $models): array {
            $picked = [];
            foreach ($models as $model) {
                $picked[] = ['slug' => (string) $model->getAttribute('slug'), 'name' => (string) $model->getAttribute('name')];
            }

            return $picked;
        };

        return [
            'type' => $pick($this->types),
            'industry' => $pick($this->industries),
            'style' => $pick($this->styles),
            'color' => $pick($this->colors),
            'font' => $pick($this->fonts),
            'site' => $pick($this->websites),
            'section' => $pick($this->sectionTypes),
            'keyword' => $pick($this->keywords),
        ];
    }

    // The count expression for the raw selects. Only ever one of two fixed
    // strings, never user input, so it is safe inside selectRaw.
    /** @return literal-string */
    private function countSql(): string
    {
        return $this->countBy === self::COUNT_SITES
            ? 'count(distinct pages.website_id)'
            : 'count(distinct pages.id)';
    }

    // ──────────────────────────────────────────────
    // 8. slugs()
    // ──────────────────────────────────────────────
    // Accepts both "?color=blue,green" (what our links build) and
    // "?color[]=blue&color[]=green" (what a plain form sends).
    /** @return list<string> */
    public static function slugs(mixed $value): array
    {
        $parts = is_array($value) ? $value : explode(',', is_string($value) ? $value : '');

        return array_values(array_slice(array_unique(array_filter(
            array_map(fn ($part) => is_string($part) ? trim($part) : '', $parts),
            fn (string $part) => $part !== '',
        )), 0, self::MAX_VALUES));
    }
}
