<?php

/**
 * ProBilling (release flag "pro-billing")
 *
 * Hides spec 009 US1 (pricing, checkout, billing) until Philippe launches
 * Pro. In production staff see it; outside production everyone does, so
 * checkout can be tested with a normal member account.
 *
 * Owner: philippe
 * Remove by: 2027-03-31
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. NAME      - the kebab-case name used by routes and React
 * 2. resolve() - staff, or everyone when preview flags are on
 * ---------------------------------------------------------
 *
 * @see .ai/rules/feature-flags.md
 * @see specs/009-pro-paywall/spec.md FR-009
 */

namespace App\Features;

use App\Models\User;

final class ProBilling
{
    // ──────────────────────────────────────────────
    // 1. NAME
    // ──────────────────────────────────────────────
    public const NAME = 'pro-billing';

    public string $name = self::NAME;

    // ──────────────────────────────────────────────
    // 2. resolve()
    // ──────────────────────────────────────────────
    // To launch: return true, then delete this flag a week later.
    public function resolve(?User $user): bool
    {
        if (config('uigarage.preview_flags')) {
            return true;
        }

        return $user?->role->canUseAdmin() ?? false;
    }
}
