<?php

/**
 * WebsitePageOrder
 *
 * The public pages of one website in their display order: by page type
 * (home first, as the taxonomy orders them), then by path. The website
 * page lists them in this order, and the page view's previous and next
 * arrows follow it (spec 004, US5).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. pages()      - visible pages, ordered
 * 2. neighbours() - the page before and after one page
 * ---------------------------------------------------------
 */

namespace App\Services\PublicSite;

use App\Models\Page;
use App\Models\Website;
use Illuminate\Support\Collection;

class WebsitePageOrder
{
    // ──────────────────────────────────────────────
    // 1. pages()
    // ──────────────────────────────────────────────
    /** @return Collection<int, Page> */
    public static function pages(Website $website): Collection
    {
        return Page::query()
            ->publiclyVisible()
            ->where('pages.website_id', $website->id)
            ->with(['pageType', 'website.industry'])
            ->get()
            ->sortBy(fn (Page $page) => [$page->pageType->position ?? PHP_INT_MAX, $page->path])
            ->values()
            ->toBase();
    }

    // ──────────────────────────────────────────────
    // 2. neighbours()
    // ──────────────────────────────────────────────
    // No wrap at the ends: the first page has no previous, the last no next.
    /** @return array{previous: Page|null, next: Page|null} */
    public static function neighbours(Page $page): array
    {
        $pages = self::pages($page->website);
        $index = $pages->search(fn (Page $candidate) => $candidate->id === $page->id);

        if ($index === false) {
            return ['previous' => null, 'next' => null];
        }

        return [
            'previous' => $index > 0 ? $pages->get($index - 1) : null,
            'next' => $pages->get($index + 1),
        ];
    }
}
