<?php

/**
 * SitemapUrls
 *
 * Lists every public URL that search engines should index, with its last
 * change date, for /sitemap.xml. It follows the same rules as each
 * page's own `noindex`, so the sitemap never lists a page that asks not
 * to be indexed (spec 006 T039).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. all()          - every entry, in a stable order
 * 2. lists()        - home, /pages, /sites and page type lists
 * 3. websites()     - each published website, its pages, its style guide
 * 4. fonts()        - font pages used by enough websites, /fonts and its categories
 * 4b. landings()    - industry and style landing pages (spec 011)
 * 4c. sectionTypes() - /sections and each section type page (spec 011)
 * 5. entry()        - one URL with an optional last change date
 * ---------------------------------------------------------
 *
 * @see App\Http\Controllers\PublicSite\SitemapController - renders the XML
 * @see App\Http\Controllers\PublicSite\PageBrowseController::seo() - list noindex rule
 * @see App\Http\Controllers\PublicSite\FontController - font noindex rule
 */

namespace App\Services\PublicSite;

use App\Http\Controllers\PublicSite\FontController;
use App\Http\Presenters\PageCardPresenter;
use App\Models\Font;
use App\Models\Industry;
use App\Models\Page;
use App\Models\PageType;
use App\Models\Section;
use App\Models\SectionType;
use App\Models\Style;
use App\Models\Website;
use App\Support\ReleaseFlags;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class SitemapUrls
{
    // ──────────────────────────────────────────────
    // 1. all()
    // ──────────────────────────────────────────────
    /** @return list<array{loc: string, lastmod: string|null}> */
    public function all(): array
    {
        return [...$this->lists(), ...$this->landings(), ...$this->sectionTypes(), ...$this->websites(), ...$this->fonts()];
    }

    // ──────────────────────────────────────────────
    // 2. lists()
    // ──────────────────────────────────────────────
    // The browse lists use the same threshold as their noindex rule: a
    // list with fewer results than index_threshold asks not to be indexed,
    // so it is left out here too. Filtered lists are never listed.
    /** @return list<array{loc: string, lastmod: string|null}> */
    private function lists(): array
    {
        $threshold = (int) config('uigarage.public.index_threshold');
        $newest = $this->date(Page::query()->publiclyVisible()->max('pages.published_at'));
        $entries = [$this->entry(route('home'), $newest)];

        if (Page::query()->publiclyVisible()->count() >= $threshold) {
            $entries[] = $this->entry(route('pages.index'), $newest);
        }

        if (Website::query()->published()->whereHas('pages', fn (Builder $pages) => $pages->publiclyVisible())->count() >= $threshold) {
            $entries[] = $this->entry(route('sites.index'), $newest);
        }

        // One count per page type in a single query, then the types with
        // enough public pages.
        $types = PageType::query()
            ->withCount(['pages' => fn ($pages) => $pages->publiclyVisible()])
            ->withMax(['pages' => fn ($pages) => $pages->publiclyVisible()], 'published_at')
            ->orderBy('slug')
            ->get();

        foreach ($types as $type) {
            // withCount and withMax add these two columns to each row.
            if ((int) $type->getAttribute('pages_count') >= $threshold) {
                $entries[] = $this->entry(route('pages.type', $type), $this->date($type->getAttribute('pages_max_published_at')));
            }
        }

        return $entries;
    }

    // ──────────────────────────────────────────────
    // 3. websites()
    // ──────────────────────────────────────────────
    // A website page and each of its public pages are always indexable.
    // The style guide is listed only once its release flag is on for
    // visitors: while it is staff-only, a crawler gets a 404 there.
    /** @return list<array{loc: string, lastmod: string|null}> */
    private function websites(): array
    {
        $guidesArePublic = ReleaseFlags::active('style-guides', null);
        $entries = [];

        Website::query()
            ->published()
            ->whereHas('pages', fn (Builder $pages) => $pages->publiclyVisible())
            ->with(['pages' => fn ($pages) => $pages->publiclyVisible()->orderBy('id'), 'styleGuide'])
            ->orderBy('slug')
            ->chunk(200, function ($websites) use (&$entries, $guidesArePublic) {
                foreach ($websites as $website) {
                    $newest = $website->pages->max('published_at');
                    $entries[] = $this->entry(route('sites.show', $website), $this->date($newest));

                    foreach ($website->pages as $page) {
                        // The presenter reads $page->website; set it so
                        // the loop does not query it again.
                        $page->setRelation('website', $website);
                        $entries[] = $this->entry(PageCardPresenter::url($page), $this->date($page->updated_at ?? $page->published_at));
                    }

                    if ($guidesArePublic && $website->styleGuide !== null) {
                        $entries[] = $this->entry(route('sites.style-guide', $website), $this->date($website->styleGuide->built_at));
                    }
                }
            });

        return $entries;
    }

    // ──────────────────────────────────────────────
    // 4. fonts()
    // ──────────────────────────────────────────────
    // A font page is indexable when enough published websites use it on
    // a public page (FontController::INDEX_THRESHOLD). System fonts have
    // no page at all.
    /** @return list<array{loc: string, lastmod: string|null}> */
    private function fonts(): array
    {
        $usage = DB::table('font_page')
            ->joinSub(Page::query()->publiclyVisible()->select(['pages.id', 'pages.website_id', 'pages.published_at']), 'public_pages', 'public_pages.id', '=', 'font_page.page_id')
            ->groupBy('font_page.font_id')
            ->havingRaw('COUNT(DISTINCT public_pages.website_id) >= ?', [FontController::INDEX_THRESHOLD])
            ->selectRaw('font_page.font_id, MAX(public_pages.published_at) as newest')
            ->pluck('newest', 'font_id');

        $fonts = Font::query()
            ->whereIn('id', $usage->keys())
            ->where('is_system', false)
            ->orderBy('slug')
            ->get();

        $entries = [];
        foreach ($fonts as $font) {
            $entries[] = $this->entry(route('fonts.show', $font), $this->date($usage[$font->id] ?? null));
        }

        // The /fonts hub and its category pages (spec 012), under the same
        // rule as their own noindex: enough public fonts in the list.
        $library = app(FontLibrary::class);
        if ($library->fonts()->count() >= FontController::INDEX_THRESHOLD) {
            $entries[] = $this->entry(route('fonts.index'), null);
        }
        foreach ($library->categories() as $category) {
            if ($category['count'] >= FontController::INDEX_THRESHOLD) {
                $entries[] = $this->entry(route('fonts.category', ['category' => $category['slug']]), null);
            }
        }

        return $entries;
    }

    // ──────────────────────────────────────────────
    // 4b. landings()
    // ──────────────────────────────────────────────
    // Same rule as the landing page's own noindex: listed from
    // landing_index_threshold public pages. One count query per term;
    // the result is cached with the sitemap, so this runs once an hour.
    /** @return list<array{loc: string, lastmod: string|null}> */
    private function landings(): array
    {
        $threshold = (int) config('uigarage.public.landing_index_threshold');
        $entries = [];

        foreach (Industry::query()->orderBy('slug')->get() as $industry) {
            $query = (new BrowseFilters)->pin($industry);
            $pages = $query->apply($query->baseQuery());
            if ((clone $pages)->count() >= $threshold) {
                $entries[] = $this->entry(route('industries.show', ['industry' => $industry->slug]), $this->date($pages->max('pages.published_at')));
            }
        }

        foreach (Style::query()->orderBy('slug')->get() as $style) {
            $query = (new BrowseFilters)->pin($style);
            $pages = $query->apply($query->baseQuery());
            if ((clone $pages)->count() >= $threshold) {
                $entries[] = $this->entry(route('styles.show', ['style' => $style->slug]), $this->date($pages->max('pages.published_at')));
            }
        }

        return $entries;
    }

    // ──────────────────────────────────────────────
    // 4c. sectionTypes()
    // ──────────────────────────────────────────────
    // A type page is listed from landing_index_threshold public sections,
    // the same rule as its noindex. One grouped query for all types.
    /** @return list<array{loc: string, lastmod: string|null}> */
    private function sectionTypes(): array
    {
        $threshold = (int) config('uigarage.public.landing_index_threshold');
        $rows = Section::query()
            ->publiclyVisible()
            ->whereHas('page', fn (Builder $pages) => $pages->publiclyVisible())
            ->selectRaw('section_type_id, COUNT(*) as total, MAX(published_at) as newest')
            ->groupBy('section_type_id')
            ->get()
            ->keyBy('section_type_id');

        if ($rows->isEmpty()) {
            return [];
        }

        $entries = [$this->entry(route('sections.index'), $this->date($rows->max('newest')))];
        foreach (SectionType::query()->whereIn('id', $rows->keys())->orderBy('slug')->get() as $type) {
            $row = $rows[$type->id];
            if ((int) $row->getAttribute('total') >= $threshold) {
                $entries[] = $this->entry(route('sections.show', ['sectionType' => $type->slug]), $this->date($row->getAttribute('newest')));
            }
        }

        return $entries;
    }

    // ──────────────────────────────────────────────
    // 5. entry()
    // ──────────────────────────────────────────────
    /** @return array{loc: string, lastmod: string|null} */
    private function entry(string $loc, ?string $lastmod): array
    {
        return ['loc' => $loc, 'lastmod' => $lastmod];
    }

    // Dates arrive as Carbon (model casts) or as strings (aggregates).
    // The sitemap wants W3C dates; a day is precise enough.
    private function date(mixed $value): ?string
    {
        if ($value instanceof CarbonInterface) {
            return $value->toDateString();
        }

        return is_string($value) && $value !== '' ? substr($value, 0, 10) : null;
    }
}
