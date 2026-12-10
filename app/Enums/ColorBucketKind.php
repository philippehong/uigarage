<?php

/**
 * ColorBucketKind
 *
 * Colour buckets come in two kinds: a hue (Blue) or a tone (Dark).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Cases - hue, tone
 * ---------------------------------------------------------
 *
 * @see PRD section 5 "Color"
 */

namespace App\Enums;

enum ColorBucketKind: string
{
    // ──────────────────────────────────────────────
    // 1. Cases
    // ──────────────────────────────────────────────
    case Hue = 'hue';
    case Tone = 'tone';
}
