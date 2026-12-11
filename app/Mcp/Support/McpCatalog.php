<?php

/**
 * McpCatalog
 *
 * Finds public websites, pages and sections by slug for the MCP tools,
 * and shapes them into the answers agents read (spec 009, US4). Every
 * lookup goes through the public scopes, so MCP never reveals a page in
 * review or a hidden section.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. website()       - a published website by slug
 * 2. page()          - a public page of that website, sections loaded
 * 3. pageSummary()   - one search result: site, page, links, sections
 * 4. sectionBrief()  - a section inside get_page
 * 5. sectionDetail() - one section with its full structured data
 * 6. pageDetail()    - get_page: summary plus every section brief
 * ---------------------------------------------------------
 *
 * @see App\Mcp\Tools\* - the four tools that use it
 */

namespace App\Mcp\Support;

use App\Enums\Device;
use App\Http\Presenters\PageCardPresenter;
use App\Http\Presenters\PageDetailPresenter;
use App\Models\Page;
use App\Models\Section;
use App\Models\Style;
use App\Models\Website;
use App\Support\PageTitle;

class McpCatalog
{
    // ──────────────────────────────────────────────
    // 1. website()
    // ──────────────────────────────────────────────
    public static function website(string $slug): ?Website
    {
        return Website::query()->published()->where('slug', $slug)->first();
    }

    // ──────────────────────────────────────────────
    // 2. page()
    // ──────────────────────────────────────────────
    public static function page(Website $website, string $slug): ?Page
    {
        $page = $website->pages()
            ->publiclyVisible()
            ->where('slug', $slug)
            ->with(['website.industry', 'website.styles', 'pageType', 'sections.sectionType'])
            ->first();

        $page?->setRelation('website', $website->loadMissing(['industry', 'styles']));

        return $page;
    }

    // ──────────────────────────────────────────────
    // 3. pageSummary()
    // ──────────────────────────────────────────────
    // Enough to choose a page: names, links and the list of its sections.
    /** @return array<string, mixed> */
    public static function pageSummary(Page $page): array
    {
        return [
            'site' => $page->website->slug,
            'site_name' => $page->website->name,
            'domain' => $page->website->domain,
            'page' => $page->slug,
            'title' => PageTitle::display($page),
            'page_type' => $page->pageType?->name,
            'industry' => $page->website->industry?->name,
            'url' => url(PageCardPresenter::url($page)),
            'live_url' => $page->url,
            'card_image' => McpImageLinks::pageCard($page),
            'sections' => $page->visibleSections()->map(fn (Section $section) => [
                'slug' => $section->slug,
                'type' => $section->sectionType->name,
                'name' => $section->title,
            ])->values()->all(),
        ];
    }

    // ──────────────────────────────────────────────
    // 4. sectionBrief()
    // ──────────────────────────────────────────────
    // Inside get_page the layout tree is left out: it can be large, and
    // get_section returns it for the one section the agent picks.
    /** @return array<string, mixed> */
    public static function sectionBrief(Section $section): array
    {
        $data = $section->structured_data ?? [];

        return [
            'slug' => $section->slug,
            'position' => $section->position,
            'type' => $section->sectionType->name,
            'name' => $section->title,
            'description' => $section->description,
            'devices' => array_map(fn (Device $device) => $device->value, $section->devices()),
            'image' => McpImageLinks::section($section, Device::Desktop) ?? self::firstImage($section),
            'tokens' => $data['tokens'] ?? null,
            'text' => $data['text'] ?? null,
        ];
    }

    // ──────────────────────────────────────────────
    // 5. sectionDetail()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    public static function sectionDetail(Page $page, Section $section, Device $device): array
    {
        return [
            'site' => $page->website->slug,
            'page' => $page->slug,
            'page_title' => PageTitle::display($page),
            'url' => url(PageCardPresenter::url($page)).'#'.$section->slug,
            'slug' => $section->slug,
            'type' => $section->sectionType->name,
            'name' => $section->title,
            'description' => $section->description,
            'device' => $device->value,
            'box' => $section->box($device),
            'image' => McpImageLinks::section($section, $device),
            'palette' => $section->palette ?? [],
            'structured_data' => $section->structured_data,
        ];
    }

    // ──────────────────────────────────────────────
    // 6. pageDetail()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    public static function pageDetail(Page $page): array
    {
        return [
            ...self::pageSummary($page),
            'description' => PageDetailPresenter::summary($page),
            'styles' => $page->website->styles->map(fn (Style $style) => $style->name)->values()->all(),
            'sections' => $page->visibleSections()->map(fn (Section $section) => self::sectionBrief($section))->values()->all(),
        ];
    }

    // A section captured on phone only still gets a picture.
    private static function firstImage(Section $section): ?string
    {
        foreach ($section->devices() as $device) {
            if ($link = McpImageLinks::section($section, $device)) {
                return $link;
            }
        }

        return null;
    }
}
