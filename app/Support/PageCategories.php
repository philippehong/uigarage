<?php

/**
 * PageCategories
 *
 * Puts page types into a few broad categories for the website page, the
 * way Mobbin splits a site into Landing pages, Blog, Support and so on.
 * There are 29 page types; a visitor browsing one site wants about 8
 * buckets, not 29.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. CATEGORIES - the categories in display order, with their page types
 * 2. of()       - the category slug for a page type slug
 * 3. name()     - the display name for a category slug
 * ---------------------------------------------------------
 *
 * TODO: move this map to a column on page_types, editable in Filament,
 * once editors need to change it without a deploy.
 *
 * @see App\Http\Controllers\PublicSite\WebsiteController - groups the pages
 */

namespace App\Support;

class PageCategories
{
    // ──────────────────────────────────────────────
    // 1. CATEGORIES
    // ──────────────────────────────────────────────
    // Order here is the order on the page. A page type missing from every
    // list (or a page with no type yet) lands in "other".
    public const CATEGORIES = [
        'landing' => ['name' => 'Landing pages', 'types' => ['home', 'landing-page', 'product-and-features', 'use-case', 'comparison-vs', 'waitlist-and-coming-soon', 'event-and-webinar', 'download']],
        'pricing' => ['name' => 'Pricing', 'types' => ['pricing']],
        'customers' => ['name' => 'Customers', 'types' => ['customers', 'case-study']],
        'blog' => ['name' => 'Blog', 'types' => ['blog-index', 'blog-post']],
        'resources' => ['name' => 'Resources', 'types' => ['docs', 'changelog', 'integrations']],
        'company' => ['name' => 'Company', 'types' => ['about', 'team', 'careers']],
        'support' => ['name' => 'Support', 'types' => ['contact']],
        'account' => ['name' => 'Sign in and sign up', 'types' => ['login', 'signup', 'onboarding']],
        'shop' => ['name' => 'Shop', 'types' => ['product-page-shop', 'collection-shop', 'cart', 'checkout']],
        'other' => ['name' => 'Other', 'types' => ['legal', '404']],
    ];

    // ──────────────────────────────────────────────
    // 2. of()
    // ──────────────────────────────────────────────
    public static function of(?string $pageTypeSlug): string
    {
        foreach (self::CATEGORIES as $slug => $category) {
            if (in_array($pageTypeSlug, $category['types'], true)) {
                return $slug;
            }
        }

        return 'other';
    }

    // ──────────────────────────────────────────────
    // 3. name()
    // ──────────────────────────────────────────────
    public static function name(string $categorySlug): string
    {
        return self::CATEGORIES[$categorySlug]['name'] ?? self::CATEGORIES['other']['name'];
    }
}
