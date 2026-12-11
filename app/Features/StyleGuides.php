<?php

/**
 * StyleGuides (release flag "style-guides")
 *
 * Hides spec 006 (style guides, fonts, text search, style cards, font
 * pages) until Philippe launches it. Staff see it, nobody else.
 *
 * Owner: philippe
 * Remove by: 2027-03-31
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. NAME      - the kebab-case name used by routes and React
 * 2. resolve() - staff only until launch
 * ---------------------------------------------------------
 *
 * @see .ai/rules/feature-flags.md
 * @see specs/006-site-style-guide/spec.md FR-025
 */

namespace App\Features;

use App\Models\User;

final class StyleGuides
{
    // ──────────────────────────────────────────────
    // 1. NAME
    // ──────────────────────────────────────────────
    public const NAME = 'style-guides';

    public string $name = self::NAME;

    // ──────────────────────────────────────────────
    // 2. resolve()
    // ──────────────────────────────────────────────
    // Admins and Editors see it. Visitors (null) and members do not.
    // To launch: return true, then delete this flag a week later.
    public function resolve(?User $user): bool
    {
        return $user?->role->canUseAdmin() ?? false;
    }
}
