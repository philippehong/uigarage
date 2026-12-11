<?php

/**
 * Device
 *
 * The three screen sizes every page is captured at, in HD.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Cases       - desktop, tablet, mobile
 * 2. cssWidth()  - viewport width in CSS pixels
 * 3. density()   - device pixel ratio used for the master image
 * 4. label()     - human name
 * ---------------------------------------------------------
 *
 * @see PRD "HD capture spec" - 2x desktop and tablet, 3x mobile
 */

namespace App\Enums;

enum Device: string
{
    // ──────────────────────────────────────────────
    // 1. Cases
    // ──────────────────────────────────────────────
    // Stored in the database and used as JSON keys in section boxes,
    // so the values never change.
    case Desktop = 'desktop';
    case Tablet = 'tablet';
    case Mobile = 'mobile';

    // ──────────────────────────────────────────────
    // 2. cssWidth()
    // ──────────────────────────────────────────────
    // The station must capture at exactly these widths, so the server
    // refuses a master that says otherwise.
    public function cssWidth(): int
    {
        return match ($this) {
            self::Desktop => 1440,
            self::Tablet => 768,
            self::Mobile => 390,
        };
    }

    // ──────────────────────────────────────────────
    // 3. density()
    // ──────────────────────────────────────────────
    public function density(): int
    {
        return match ($this) {
            self::Desktop, self::Tablet => 2,
            self::Mobile => 3,
        };
    }

    // ──────────────────────────────────────────────
    // 4. label()
    // ──────────────────────────────────────────────
    public function label(): string
    {
        return ucfirst($this->value);
    }
}
