<?php

/**
 * AltText
 *
 * Alt text and image captions built from our own data (spec 011, FR-017),
 * so every public screenshot describes itself the same way in the page,
 * in JSON-LD and in the Markdown twin. DESIGN.md section 9: "name the
 * section and the site".
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. section() - "Pricing table section from Stripe"
 * ---------------------------------------------------------
 *
 * @see App\Http\Controllers\PublicSite\PageController - JSON-LD images
 */

namespace App\Support;

use App\Models\Section;
use App\Models\Website;

class AltText
{
    // ──────────────────────────────────────────────
    // 1. section()
    // ──────────────────────────────────────────────
    // The editor's section name when there is one ("Plans and prices"),
    // else its type (always set), so the caption is never empty.
    public static function section(Section $section, Website $website): string
    {
        $name = trim((string) ($section->title ?: $section->sectionType->name));

        return "{$name} section from {$website->name}";
    }
}
