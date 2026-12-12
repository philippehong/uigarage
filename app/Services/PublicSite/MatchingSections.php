<?php

/**
 * MatchingSections
 *
 * Which sections of a page made it a result. The filters that live on
 * sections (the words a section says, section type, color, keyword)
 * narrow a list to pages, but a person then needs to see WHERE on the
 * page the match is. This class finds those sections, so a card can open
 * the page on the first one and the page view can mark every one.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. applies()    - is any section filter on?
 * 2. query()      - sections that pass every section filter at once
 * 3. forPages()   - per card: the first match, a quote, how many, and why
 * 4. forPage()    - every match on one page, for the page view
 * 5. label()      - "Says: pricing" or "Pricing table, Blue"
 * 6. linkQuery()  - the query string a card carries to the page view
 * ---------------------------------------------------------
 *
 * @see App\Services\PublicSite\BrowseFilters      - reads the filters
 * @see App\Services\PublicSite\SectionTextSearch  - the word search itself
 * @see App\Http\Controllers\PublicSite\PageBrowseController - the cards
 * @see App\Http\Controllers\PublicSite\PageController       - the page view
 */

namespace App\Services\PublicSite;

use App\Enums\Device;
use App\Models\Page;
use App\Models\Section;
use Illuminate\Database\Eloquent\Builder;

class MatchingSections
{
    // ──────────────────────────────────────────────
    // 1. applies()
    // ──────────────────────────────────────────────
    // Industry, style, page type, font and website describe the whole
    // page, so they never point at a section. Only these four do.
    public static function applies(BrowseFilters $filters): bool
    {
        return $filters->search !== null
            || $filters->sectionTypes->isNotEmpty()
            || $filters->colors->isNotEmpty()
            || $filters->keywords->isNotEmpty();
    }

    // ──────────────────────────────────────────────
    // 2. query()
    // ──────────────────────────────────────────────
    // One section must pass every section filter, so "Pricing table" plus
    // "Blue" marks the blue pricing table, not every blue section.
    /** @return Builder<Section> */
    public static function query(BrowseFilters $filters): Builder
    {
        $sections = Section::query()->publiclyVisible();

        if ($filters->sectionTypes->isNotEmpty()) {
            $sections->whereIn('sections.section_type_id', $filters->sectionTypes->modelKeys());
        }

        if ($filters->colors->isNotEmpty()) {
            $colorIds = $filters->colors->modelKeys();
            $sections->whereHas('colorBuckets', fn (Builder $bucket) => $bucket->whereIn('color_buckets.id', $colorIds));
        }

        if ($filters->keywords->isNotEmpty()) {
            $keywordIds = $filters->keywords->modelKeys();
            $sections->whereHas('keywords', fn (Builder $keyword) => $keyword->whereIn('keywords.id', $keywordIds));
        }

        $words = $filters->search !== null ? SectionTextSearch::words($filters->search) : [];
        if ($words !== []) {
            SectionTextSearch::whereSections($sections, $words);
        }

        return $sections;
    }

    // ──────────────────────────────────────────────
    // 3. forPages()
    // ──────────────────────────────────────────────
    // For one page of cards (a few dozen at most), in one query. A page
    // found by its title alone gets reason "title", so the card can say
    // why it is there instead of looking random.
    /**
     * @param  array<int, int|string>  $pageIds  page keys from modelKeys()
     * @return array<int, array{section: string|null, snippet: string|null, count: int, reason: string}>
     */
    public static function forPages(array $pageIds, BrowseFilters $filters): array
    {
        if ($pageIds === [] || ! self::applies($filters)) {
            return [];
        }

        $words = $filters->search !== null ? SectionTextSearch::words($filters->search) : [];
        $sections = self::query($filters)
            ->whereIn('sections.page_id', $pageIds)
            ->orderBy('sections.page_id')
            ->orderBy('sections.position')
            ->get(['sections.id', 'sections.page_id', 'sections.position', 'sections.slug', 'sections.search_text']);

        $matches = [];
        foreach ($sections as $section) {
            if (isset($matches[$section->page_id])) {
                $matches[$section->page_id]['count']++;

                continue;
            }

            $matches[$section->page_id] = [
                'section' => $section->slug,
                'snippet' => $words !== [] ? SectionTextSearch::snippet((string) $section->search_text, $words) : null,
                'count' => 1,
                'reason' => 'sections',
            ];
        }

        // A word search also finds pages by their title. Those pages have
        // no section to open on.
        if ($words !== []) {
            foreach ($pageIds as $pageId) {
                $matches[(int) $pageId] ??= ['section' => null, 'snippet' => null, 'count' => 0, 'reason' => 'title'];
            }
        }

        return $matches;
    }

    // ──────────────────────────────────────────────
    // 4. forPage()
    // ──────────────────────────────────────────────
    // Every matching section of one page, top to bottom. The quote is
    // only there for a word search: a color has nothing to quote.
    /** @return list<array{slug: string, snippet: string|null}> */
    public static function forPage(Page $page, BrowseFilters $filters): array
    {
        if (! self::applies($filters)) {
            return [];
        }

        $words = $filters->search !== null ? SectionTextSearch::words($filters->search) : [];

        // array_values() makes the list explicit: a Collection's all()
        // keeps its keys, so the page view could get gaps after a filter.
        return array_values(self::query($filters)
            ->where('sections.page_id', $page->id)
            ->orderBy('sections.position')
            ->get(['sections.id', 'sections.slug', 'sections.search_text'])
            ->map(fn (Section $section) => [
                'slug' => (string) $section->slug,
                'snippet' => $words !== [] ? SectionTextSearch::snippet((string) $section->search_text, $words) : null,
            ])
            ->all());
    }

    // ──────────────────────────────────────────────
    // 5. label()
    // ──────────────────────────────────────────────
    // What the page view's strip says it is showing.
    public static function label(BrowseFilters $filters): string
    {
        if ($filters->search !== null) {
            return "Says: {$filters->search}";
        }

        return $filters->sectionTypes->pluck('name')
            ->merge($filters->colors->pluck('name'))
            ->merge($filters->keywords->pluck('name'))
            ->implode(', ');
    }

    // ──────────────────────────────────────────────
    // 6. linkQuery()
    // ──────────────────────────────────────────────
    // Only the section filters and the device travel to the page view:
    // the rest describe the page, which the page view already is.
    public static function linkQuery(BrowseFilters $filters, ?Device $device): string
    {
        $query = array_filter([
            'q' => $filters->search,
            'section' => $filters->sectionTypes->pluck('slug')->sort()->implode(','),
            'color' => $filters->colors->pluck('slug')->sort()->implode(','),
            'keyword' => $filters->keywords->pluck('slug')->sort()->implode(','),
            'device' => $device?->value,
        ], fn (?string $value) => $value !== null && $value !== '');

        return http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
}
