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
 * ---------------------------------------------------------
 *
 * @see App\Http\Controllers\PublicSite\HomeController - the caller
 * @see resources/js/components/public/site-card.tsx   - the card
 */

namespace App\Http\Presenters;

use App\Models\Page;
use App\Models\Website;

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
}
