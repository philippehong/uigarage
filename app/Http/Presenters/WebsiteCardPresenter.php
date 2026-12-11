<?php

/**
 * WebsiteCardPresenter
 *
 * Shapes a website for the "Newest sites" cards on the home page and
 * gives every view the site icon URL (spec 004). The cover is the card
 * image of the site's first page (home first, by page type order).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. present() - name, link, icon, industry, page count, cover
 * 2. icon()    - public URL of the 256x256 site icon, or null
 * 3. covers()  - the first public page of each site, home first
 * ---------------------------------------------------------
 *
 * @see App\Http\Controllers\PublicSite\HomeController       - newest sites
 * @see App\Http\Controllers\PublicSite\SiteBrowseController - the Sites list
 * @see resources/js/components/public/site-card.tsx   - the card
 */

namespace App\Http\Presenters;

use App\Models\Page;
use App\Models\Website;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

class WebsiteCardPresenter
{
    // ──────────────────────────────────────────────
    // 1. present()
    // ──────────────────────────────────────────────
    // Expects website.industry loaded and public_pages_count counted.
    /** @return array<string, mixed> */
    public static function present(Website $website, ?Page $cover): array
    {
        return [
            'id' => $website->id,
            'name' => $website->name,
            'domain' => $website->domain,
            'url' => route('sites.show', ['website' => $website->slug]),
            'icon' => self::icon($website),
            'industry' => $website->industry?->name,
            'pages' => (int) ($website->getAttribute('public_pages_count') ?? 0),
            'image' => $cover ? PageCardPresenter::card($cover) : null,
        ];
    }

    // ──────────────────────────────────────────────
    // 2. icon()
    // ──────────────────────────────────────────────
    public static function icon(Website $website): ?string
    {
        return $website->icon_path ? PublicImage::url($website->icon_path) : null;
    }

    // ──────────────────────────────────────────────
    // 3. covers()
    // ──────────────────────────────────────────────
    // One query for a whole list of sites, then the first page of each in
    // the same order as the website page (page type order, then path).
    // Used by the home page and the Sites list.
    /**
     * @param  EloquentCollection<int, Website>  $websites
     * @return Collection<int, Page>
     */
    public static function covers(EloquentCollection $websites): Collection
    {
        return Page::query()
            ->publiclyVisible()
            ->whereIn('pages.website_id', $websites->modelKeys())
            ->with('pageType')
            ->get()
            ->groupBy('website_id')
            ->map(fn (Collection $pages) => $pages
                ->sortBy(fn (Page $page) => [$page->pageType->position ?? PHP_INT_MAX, $page->path])
                ->first());
    }
}
