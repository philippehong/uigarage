<?php

/**
 * LlmsTxt
 *
 * Builds /llms.txt (llmstxt.org format, spec 011, US5, FR-021): what UI
 * Garage is, how to cite it, and links to the hubs an AI answer engine
 * should read: page types, industries, styles and section types, each
 * with enough public pages to be worth it. Plus the Markdown twins.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. build()        - the whole document
 * 2. pageTypes()    - /pages/{type} with index_threshold pages
 * 3. landings()     - industries and styles with 3+ pages
 * 4. sectionTypes() - /sections/{type} with 3+ sections
 * 5. link()         - one "- [name](url): note" line
 * ---------------------------------------------------------
 *
 * @see App\Http\Controllers\PublicSite\SitemapController::llms()
 * @see App\Services\PublicSite\SitemapUrls - same thresholds
 */

namespace App\Services\AiSearch;

use App\Models\Industry;
use App\Models\Page;
use App\Models\PageType;
use App\Models\Section;
use App\Models\SectionType;
use App\Models\Style;
use App\Models\Website;
use App\Services\PublicSite\BrowseFilters;
use App\Support\ReleaseFlags;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class LlmsTxt
{
    // ──────────────────────────────────────────────
    // 1. build()
    // ──────────────────────────────────────────────
    public function build(): string
    {
        $pages = Page::query()->publiclyVisible()->count();
        $sites = Website::query()->published()->whereHas('pages', fn (Builder $query) => $query->publiclyVisible())->count();

        $lines = [
            '# UI Garage',
            '',
            "> A free library of real website designs: {$pages} pages from {$sites} live websites, captured on desktop, tablet and phone. Every page is cut into sections (hero, pricing table, footer...) and tagged by page type, industry, style, colour and font. Each section can be copied as a prompt for Claude, ChatGPT, Cursor or v0.",
            '',
            'Browsing, downloads, style guides and Copy prompt are free. Pro ($8 a month or $39 a year) adds an MCP server and an agent skill, so coding agents can search the library while they build.',
            '',
            'How to cite: link the page on UI Garage (addresses look like '.url('/sites/stripe/pricing').'), and the section anchor when you mean one section (#pricing-table). Every page has a Markdown version: add .md to its address.',
            '',
            '## Start here',
            '',
            $this->link('All pages', route('pages.index'), 'every captured page, newest first'),
            $this->link('All websites', route('sites.index'), 'every captured website'),
            $this->link('Sections by type', route('sections.index'), 'real examples of each section type'),
            $this->link('Fonts by category', route('fonts.index'), 'fonts used on real websites: sans serif, serif, slab, monospace, script, display'),
            $this->link('Sitemap', route('sitemap'), 'every indexable URL'),
        ];

        // Pricing is only live once its release flag is on for guests.
        if (ReleaseFlags::active('pro-billing', null)) {
            $lines[] = $this->link('Pricing', route('pricing'), 'what is free and what Pro adds');
        }

        foreach (['Page types' => $this->pageTypes(), 'Industries' => $this->landings(Industry::query()->orderBy('name')->get()), 'Styles' => $this->landings(Style::query()->orderBy('name')->get()), 'Section types' => $this->sectionTypes()] as $title => $links) {
            if ($links !== []) {
                $lines = [...$lines, '', "## {$title}", '', ...$links];
            }
        }

        return implode("\n", $lines)."\n";
    }

    // ──────────────────────────────────────────────
    // 2. pageTypes()
    // ──────────────────────────────────────────────
    /** @return list<string> */
    private function pageTypes(): array
    {
        $threshold = (int) config('uigarage.public.index_threshold');

        return array_values(PageType::query()
            ->withCount(['pages' => fn ($pages) => $pages->publiclyVisible()])
            ->orderBy('name')
            ->get()
            ->filter(fn (PageType $type) => (int) $type->getAttribute('pages_count') >= $threshold)
            ->map(fn (PageType $type) => $this->link("{$type->name} pages", route('pages.type', $type), $type->getAttribute('pages_count').' examples'))
            ->all());
    }

    // ──────────────────────────────────────────────
    // 3. landings()
    // ──────────────────────────────────────────────
    // Same rule as the landing page's noindex and the sitemap.
    /**
     * @param  Collection<int, Industry>|Collection<int, Style>  $terms
     * @return list<string>
     */
    private function landings(Collection $terms): array
    {
        $threshold = (int) config('uigarage.public.landing_index_threshold');
        $links = [];

        foreach ($terms as $term) {
            $filters = (new BrowseFilters)->pin($term);
            $count = $filters->apply($filters->baseQuery())->count();
            if ($count < $threshold) {
                continue;
            }

            $url = $term instanceof Industry
                ? route('industries.show', ['industry' => $term->slug])
                : route('styles.show', ['style' => $term->slug]);
            $links[] = $this->link("{$term->name} websites", $url, "{$count} pages");
        }

        return $links;
    }

    // ──────────────────────────────────────────────
    // 4. sectionTypes()
    // ──────────────────────────────────────────────
    /** @return list<string> */
    private function sectionTypes(): array
    {
        $threshold = (int) config('uigarage.public.landing_index_threshold');
        $counts = Section::query()
            ->publiclyVisible()
            ->whereHas('page', fn (Builder $pages) => $pages->publiclyVisible())
            ->selectRaw('section_type_id, COUNT(*) as total')
            ->groupBy('section_type_id')
            ->pluck('total', 'section_type_id');

        return array_values(SectionType::query()
            ->whereIn('id', $counts->filter(fn ($total) => (int) $total >= $threshold)->keys())
            ->orderBy('name')
            ->get()
            ->map(fn (SectionType $type) => $this->link("{$type->name} examples", route('sections.show', ['sectionType' => $type->slug]), "{$counts[$type->id]} sections"))
            ->all());
    }

    // ──────────────────────────────────────────────
    // 5. link()
    // ──────────────────────────────────────────────
    private function link(string $name, string $url, string $note): string
    {
        return "- [{$name}]({$url}): {$note}";
    }
}
