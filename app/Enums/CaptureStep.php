<?php

/**
 * CaptureStep
 *
 * The pipeline step where a page failed, saved next to the reason.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Cases - discover, capture, segment, tag, colors, publish
 * ---------------------------------------------------------
 *
 * @see App\Enums\FailureReason - what went wrong at that step
 */

namespace App\Enums;

enum CaptureStep: string
{
    // ──────────────────────────────────────────────
    // 1. Cases
    // ──────────────────────────────────────────────
    case Discover = 'discover';
    case Capture = 'capture';
    case Segment = 'segment';
    case Tag = 'tag';
    case Colors = 'colors';
    case Publish = 'publish';
}
