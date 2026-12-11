<?php

/**
 * ProtectedSlugs
 *
 * Category values that code refers to by slug. Editors can rename them,
 * but not delete them: the station sends these slugs with every capture,
 * and the server refuses a capture that names a slug it does not know.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. SECTION_TYPES - slugs the station's section guesser can send
 * 2. PAGE_TYPES    - slugs the station and PageTypeGuesser can send
 * 3. isProtected() - is this value one of them
 * ---------------------------------------------------------
 *
 * Kept in step by Tests\Feature\Taxonomy\ProtectedSlugsTest, which reads
 * the station and guesser files and fails when a slug there is missing here.
 *
 * @see station/lib/sections.mjs      - guessType()
 * @see station/lib/urls.mjs          - pageTypeFromPath()
 * @see App\Support\PageTypeGuesser   - server-side page type rules
 */

namespace App\Support\Taxonomy;

use App\Models\PageType;
use App\Models\SectionType;
use Illuminate\Database\Eloquent\Model;

class ProtectedSlugs
{
    // ──────────────────────────────────────────────
    // 1. SECTION_TYPES
    // ──────────────────────────────────────────────
    public const SECTION_TYPES = [
        'navbar', 'footer', 'hero', 'pricing-table', 'faq', 'newsletter-signup',
        'contact-form', 'testimonials', 'logo-cloud', 'stats-and-metrics',
        'integrations', 'how-it-works', 'video', 'cta-banner', 'features-grid',
        'feature-highlight',
    ];

    // ──────────────────────────────────────────────
    // 2. PAGE_TYPES
    // ──────────────────────────────────────────────
    public const PAGE_TYPES = [
        'home', 'pricing', 'about', 'customers', 'case-study', 'contact',
        'blog-index', 'blog-post', 'changelog', 'careers', 'integrations',
        'product-and-features', 'docs', 'login', 'signup', 'legal',
        'comparison-vs', 'event-and-webinar', 'waitlist-and-coming-soon', '404',
    ];

    // ──────────────────────────────────────────────
    // 3. isProtected()
    // ──────────────────────────────────────────────
    public static function isProtected(Model $term): bool
    {
        $slug = (string) $term->getAttribute('slug');

        return match (true) {
            $term instanceof SectionType => in_array($slug, self::SECTION_TYPES, true),
            $term instanceof PageType => in_array($slug, self::PAGE_TYPES, true),
            default => false,
        };
    }
}
