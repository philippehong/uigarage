<?php

/**
 * SiteCardPresenter
 *
 * Turns a published website into the array a site card needs on the home
 * page: its icon, name, industry, how many pages are public, and the card
 * image of its cover page. Only public image URLs go out.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. present()   - one site card
 * 2. coverPage() - the page whose card stands for the website
 * ---------------------------------------------------------
 *
 * @see resources/js/components/public/site-card.tsx - renders it
 * @see App\Http\Presenters\PageCardPresenter         - card image and icon
 */

namespace App\Http\Presenters;

use App\Models\Page;
use App\Models\Website;
use Illuminate\Support\Collection;

class SiteCardPresenter
{
    // ──────────────────────────────────────────────
    // 1. present()
    // ──────────────────────────────────────────────
    // Expects website.industry loaded and $pages to hold only publicly
    // visible pages of this website, with pageType loaded.
    /**
     * @param  Collection<int, Page>  $pages
     * @return array<string, mixed>
     */
    public static function present(Website $website, Collection $pages): array
    {
        $cover = self::coverPage($pages);

        return [
            'id' => $website->id,
            ...PageCardPresenter::website($website),
            'industry' => $website->industry?->name,
            'pageCount' => $pages->count(),
            'image' => $cover ? PageCardPresenter::card($cover) : null,
            'alt' => "{$website->name} website",
        ];
    }

    // ──────────────────────────────────────────────
    // 2. coverPage()
    // ──────────────────────────────────────────────
    // Same order as the website page: page type position first (Home is
    // first), then the shortest path, so "/" wins over "/home".
    /** @param Collection<int, Page> $pages */
    public static function coverPage(Collection $pages): ?Page
    {
        return $pages
            ->sortBy(fn (Page $page) => [$page->pageType->position ?? PHP_INT_MAX, strlen($page->path), $page->path])
            ->first();
    }
}
