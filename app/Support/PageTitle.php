<?php

/**
 * PageTitle
 *
 * Builds the name we show for a captured page: the website name plus a
 * short page name taken from the URL ("GitHub Pricing", "Stripe Pricing",
 * "GitHub Copilot"). A site's own HTML title is written for its own
 * Google results ("GitHub · Change is constant. GitHub keeps you ahead.
 * · GitHub"), so it is long, full of slogans and styled differently on
 * every site. That title is kept in pages.original_title, never shown
 * as the headline.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. for()       - "GitHub Pricing", the default display name
 * 2. pageName()  - "Pricing" from "/au/pricing", "Home" from "/"
 * 3. seo()       - "GitHub Pricing page design", the browser tab title
 * 4. isCustom()  - did an editor choose the current name?
 * ---------------------------------------------------------
 *
 * Used by: StationResultWriter, PageReviewService, the page presenters,
 * PageController (SEO), PagesCleanTitlesCommand
 */

namespace App\Support;

use App\Models\Page;
use Illuminate\Support\Str;

class PageTitle
{
    // ──────────────────────────────────────────────
    // 1. for()
    // ──────────────────────────────────────────────
    public static function for(Page $page): string
    {
        $website = $page->website->name;

        return $website.' '.self::pageName((string) $page->path, $page->pageType?->name, $website);
    }

    // ──────────────────────────────────────────────
    // 2. pageName()
    // ──────────────────────────────────────────────
    // The last part of the URL, tidied up. A first part that looks like a
    // locale ("au", "en-us") is dropped when more follows, so
    // "/au/pricing" is "Pricing". A part that reads like an id
    // ("x7k2q9", "12345") says nothing, so the page type is used instead.
    // The website name is dropped when the URL repeats it
    // ("/stripe-connect" on Stripe is "Connect", not "Stripe Stripe connect").
    public static function pageName(string $path, ?string $pageType = null, ?string $website = null): string
    {
        $parts = array_values(array_filter(explode('/', Str::lower(trim(parse_url($path, PHP_URL_PATH) ?: '/')))));

        if (count($parts) > 1 && preg_match('/^[a-z]{2}(-[a-z]{2,4})?$/', $parts[0])) {
            array_shift($parts);
        }

        if ($parts === []) {
            return 'Home';
        }

        $last = urldecode((string) end($parts));
        $last = (string) preg_replace('/\.(html?|php|aspx?)$/', '', $last);
        $words = trim((string) preg_replace('/[\s_\-+.]+/', ' ', $last));

        if ($website !== null) {
            $words = trim((string) preg_replace('/^'.preg_quote(Str::lower($website), '/').'\b\s*/', '', $words));
        }

        // Digits usually mean an id or a campaign code ("x7k2", "q4 promo").
        if ($words === '' || preg_match('/\d/', $words) === 1) {
            return $pageType ?: 'Page';
        }

        return Str::limit(Str::ucfirst($words), 60, '');
    }

    // ──────────────────────────────────────────────
    // 3. seo()
    // ──────────────────────────────────────────────
    // People search for "pricing page design", so the tab title says it.
    // The layout adds " - UI Garage".
    public static function seo(Page $page): string
    {
        return self::display($page).' page design';
    }

    // The name shown everywhere: the editor's choice, else the default.
    public static function display(Page $page): string
    {
        return $page->title ?: self::for($page);
    }

    // ──────────────────────────────────────────────
    // 4. isCustom()
    // ──────────────────────────────────────────────
    // A name is the editor's own when it is neither empty, the default,
    // nor the site's HTML title. A page with no original_title predates
    // our names: its title is the site's HTML title, never an editor's.
    public static function isCustom(Page $page): bool
    {
        return filled($page->title)
            && $page->original_title !== null
            && $page->title !== self::for($page)
            && $page->title !== $page->original_title;
    }
}
