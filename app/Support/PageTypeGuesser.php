<?php

/**
 * PageTypeGuesser
 *
 * Guesses a page's type with rules, no AI (spec 006, auto-fill). First the
 * address ("/pricing", "/homepage"), then the page's own words: its HTML
 * title, Open Graph title and first h1 ("Pricing | Linear" -> Pricing).
 * Returns a page type slug, or null when no rule is sure. The auto-fill
 * then asks the AI tagger for the pages still without a type.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. PATH_RULES  - address patterns, the same as station/lib/urls.mjs
 * 2. TEXT_RULES  - words in a title or h1, most specific first
 * 3. guess()     - path first, then title, OG title, h1
 * 4. fromPath()  - one address
 * 5. fromText()  - one title or heading
 * ---------------------------------------------------------
 *
 * @see station/lib/urls.mjs pageTypeFromPath() - the station's copy of the path rules
 * @see App\Services\Station\StationResultWriter - uses it when the station sent no type
 * @see App\Services\Autofill\WebsiteAutofill    - uses it before asking the AI
 */

namespace App\Support;

class PageTypeGuesser
{
    // ──────────────────────────────────────────────
    // 1. PATH_RULES
    // ──────────────────────────────────────────────
    // Keep in step with PAGE_TYPE_RULES in station/lib/urls.mjs. A few
    // extra rules here (login, legal) are for pages the station does not
    // pick from the navigation but an editor may add by hand.
    private const PATH_RULES = [
        '#^/(home|homepage|index(\.html?)?)?$#' => 'home',
        '#^/(pricing|plans)$#' => 'pricing',
        '#^/(about|about-us|company)$#' => 'about',
        '#^/(customers|case-studies|stories)$#' => 'customers',
        '#^/(customers|case-studies|stories)/[^/]+$#' => 'case-study',
        '#^/(contact|contact-us|contact-sales)$#' => 'contact',
        '#^/(blog|news)$#' => 'blog-index',
        '#^/(blog|news)/[^/]+$#' => 'blog-post',
        '#^/(changelog|releases|release-notes)$#' => 'changelog',
        '#^/(careers|jobs)$#' => 'careers',
        '#^/(integrations|marketplace)$#' => 'integrations',
        '#^/(product|products|features|platform|enterprise|security|solutions)(/[^/]+)?$#' => 'product-and-features',
        '#^/docs(/|$)#' => 'docs',
        '#^/(login|signin|sign-in)$#' => 'login',
        '#^/(signup|sign-up|register|join)$#' => 'signup',
        '#^/(privacy|terms|legal|cookies|privacy-policy|terms-of-service)(/|$)#' => 'legal',
        '#/(vs|compare)(/|-|$)#' => 'comparison-vs',
    ];

    // ──────────────────────────────────────────────
    // 2. TEXT_RULES
    // ──────────────────────────────────────────────
    // Whole words, case ignored. Most specific first: "Customer stories"
    // must win before a later, looser rule could match.
    private const TEXT_RULES = [
        '/\b(pricing|plans and pricing|plans & pricing)\b/i' => 'pricing',
        '/\b(changelog|release notes|what\'s new)\b/i' => 'changelog',
        '/\b(careers|jobs|we\'re hiring|join (our|the) team)\b/i' => 'careers',
        '/\b(customer stories|case studies|our customers)\b/i' => 'customers',
        '/\b(contact (us|sales)|talk to sales|get in touch)\b/i' => 'contact',
        '/\b(about us|our story|our mission)\b/i' => 'about',
        '/\b(integrations|marketplace)\b/i' => 'integrations',
        '/\b(documentation|developer docs|api reference)\b/i' => 'docs',
        '/\b(privacy policy|terms of (service|use)|cookie policy)\b/i' => 'legal',
        '/\b(log in|sign in)\b/i' => 'login',
        '/\b(webinars?|events?)\b/i' => 'event-and-webinar',
        '/\b(join the waitlist|coming soon)\b/i' => 'waitlist-and-coming-soon',
        '/\b(page not found|404)\b/i' => '404',
        '/\s(vs\.?|versus)\s/i' => 'comparison-vs',
        '/^blog\b|\bblog$/i' => 'blog-index',
    ];

    // ──────────────────────────────────────────────
    // 3. guess()
    // ──────────────────────────────────────────────
    // The address is the strongest hint, so it goes first. Texts are tried
    // in the order given (title, OG title, h1).
    public static function guess(string $path, ?string ...$texts): ?string
    {
        $fromPath = self::fromPath($path);

        if ($fromPath !== null) {
            return $fromPath;
        }

        foreach ($texts as $text) {
            $fromText = self::fromText($text);

            if ($fromText !== null) {
                return $fromText;
            }
        }

        return null;
    }

    // ──────────────────────────────────────────────
    // 4. fromPath()
    // ──────────────────────────────────────────────
    // A trailing slash and the case do not change the page.
    public static function fromPath(string $path): ?string
    {
        $clean = '/'.trim(strtolower((string) parse_url($path, PHP_URL_PATH)), '/');
        $clean = $clean === '/' ? '/' : rtrim($clean, '/');

        foreach (self::PATH_RULES as $pattern => $slug) {
            if (preg_match($pattern, $clean) === 1) {
                return $slug;
            }
        }

        return null;
    }

    // ──────────────────────────────────────────────
    // 5. fromText()
    // ──────────────────────────────────────────────
    // Titles often end with the brand ("Pricing | Linear"). Only the first
    // part is read, so a brand or slogan in the rest cannot mislead.
    public static function fromText(?string $text): ?string
    {
        $parts = preg_split('/\s+[|·•–—-]\s+/u', (string) $text);
        $first = trim($parts === false ? (string) $text : $parts[0]);

        if ($first === '') {
            return null;
        }

        foreach (self::TEXT_RULES as $pattern => $slug) {
            if (preg_match($pattern, $first) === 1) {
                return $slug;
            }
        }

        return null;
    }
}
