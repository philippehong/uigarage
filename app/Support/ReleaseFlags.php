<?php

/**
 * ReleaseFlags
 *
 * The list of release flags and the one place that checks them, for the
 * `flag:` middleware and the `active_flags` prop React reads.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. FLAGS    - name => flag class
 * 2. active() - is one flag on for this user (or a visitor)
 * 3. all()    - names of the flags that are on, for Inertia
 * ---------------------------------------------------------
 *
 * @see .ai/rules/feature-flags.md
 * @see resources/js/lib/feature-flags.ts - FLAG_NAMES mirrors FLAGS
 */

namespace App\Support;

use App\Features\Mcp;
use App\Features\ProBilling;
use App\Features\Saves;
use App\Features\StyleGuides;
use App\Models\User;
use InvalidArgumentException;
use Laravel\Pennant\Feature;

class ReleaseFlags
{
    // ──────────────────────────────────────────────
    // 1. FLAGS
    // ──────────────────────────────────────────────
    /** @var array<string, class-string> */
    public const FLAGS = [
        StyleGuides::NAME => StyleGuides::class,
        ProBilling::NAME => ProBilling::class,
        Saves::NAME => Saves::class,
        Mcp::NAME => Mcp::class,
    ];

    // ──────────────────────────────────────────────
    // 2. active()
    // ──────────────────────────────────────────────
    // Checked against the signed-in user, or against "nobody" for a
    // visitor, so a guest never inherits someone else's answer.
    public static function active(string $name, ?User $user): bool
    {
        $class = self::FLAGS[$name] ?? throw new InvalidArgumentException("Unknown release flag \"{$name}\".");

        return Feature::for($user)->active($class);
    }

    // ──────────────────────────────────────────────
    // 3. all()
    // ──────────────────────────────────────────────
    /** @return list<string> */
    public static function all(?User $user): array
    {
        $active = [];
        foreach (array_keys(self::FLAGS) as $name) {
            if (self::active($name, $user)) {
                $active[] = $name;
            }
        }

        return $active;
    }
}
