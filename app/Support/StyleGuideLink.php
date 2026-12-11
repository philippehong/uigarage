<?php

/**
 * StyleGuideLink
 *
 * The "Style guide" link a website or page view shows (spec 006, US1):
 * only when the site has a built guide and the style-guides flag is on
 * for the person looking.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. for() - the URL, or null
 * ---------------------------------------------------------
 *
 * @see App\Http\Controllers\PublicSite\WebsiteController
 * @see App\Http\Controllers\PublicSite\PageController
 */

namespace App\Support;

use App\Features\StyleGuides;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteStyleGuide;

class StyleGuideLink
{
    // ──────────────────────────────────────────────
    // 1. for()
    // ──────────────────────────────────────────────
    public static function for(Website $website, ?User $user): ?string
    {
        if (! ReleaseFlags::active(StyleGuides::NAME, $user)) {
            return null;
        }

        $hasGuide = WebsiteStyleGuide::query()->where('website_id', $website->id)->exists();

        return $hasGuide ? route('sites.style-guide', ['website' => $website->slug]) : null;
    }
}
