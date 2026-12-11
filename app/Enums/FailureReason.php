<?php

/**
 * FailureReason
 *
 * The fixed list of reasons a page can fail, from the pipeline tech spec.
 * A fixed list (not free text) lets the admin group and retry failures.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Cases   - one per failure the tech spec names
 * 2. label() - human name for the admin
 * ---------------------------------------------------------
 *
 * @see App\Enums\CaptureStep - the step the reason belongs to
 */

namespace App\Enums;

enum FailureReason: string
{
    // ──────────────────────────────────────────────
    // 1. Cases
    // ──────────────────────────────────────────────
    case RobotsDisallowed = 'robots_disallowed';
    case OptedOut = 'opted_out';
    case LoginRequired = 'login_required';
    case Timeout = 'timeout';
    case Blocked = 'blocked';
    case BlankPage = 'blank_page';
    case OverlayNotClosed = 'overlay_not_closed';
    case SegmentFailed = 'segment_failed';
    case AiInvalidOutput = 'ai_invalid_output';
    case AiRefused = 'ai_refused';
    case AiMaxTokens = 'ai_max_tokens';
    case AiBudgetReached = 'ai_budget_reached';
    case StorageFailed = 'storage_failed';
    case PublishFailed = 'publish_failed';

    // ──────────────────────────────────────────────
    // 2. label()
    // ──────────────────────────────────────────────
    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }
}
