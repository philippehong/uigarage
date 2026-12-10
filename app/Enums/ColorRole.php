<?php

/**
 * ColorRole
 *
 * How a colour bucket applies to a section: its background hue, its accent
 * hue, or one of its tones. A search for "blue" matches background or
 * accent, a search for "dark" matches the tone (PRD section 5).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Cases - background, accent, tone
 * ---------------------------------------------------------
 */

namespace App\Enums;

enum ColorRole: string
{
    // ──────────────────────────────────────────────
    // 1. Cases
    // ──────────────────────────────────────────────
    case Background = 'background';
    case Accent = 'accent';
    case Tone = 'tone';
}
