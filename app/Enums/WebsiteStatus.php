<?php

/**
 * WebsiteStatus
 *
 * Where a website is in the pipeline, from queued to published.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Cases   - queued, capturing, in_review, published, failed, skipped
 * 2. label() - human name for the admin
 * 3. color() - Filament badge colour
 * ---------------------------------------------------------
 *
 * @see specs/001-first-real-slice/data-model.md - allowed transitions
 */

namespace App\Enums;

enum WebsiteStatus: string
{
    // ──────────────────────────────────────────────
    // 1. Cases
    // ──────────────────────────────────────────────
    case Queued = 'queued';
    case Capturing = 'capturing';
    case InReview = 'in_review';
    case Published = 'published';
    case Failed = 'failed';
    case Skipped = 'skipped';

    // ──────────────────────────────────────────────
    // 2. label()
    // ──────────────────────────────────────────────
    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Queued',
            self::Capturing => 'Capturing',
            self::InReview => 'In review',
            self::Published => 'Published',
            self::Failed => 'Failed',
            self::Skipped => 'Skipped',
        };
    }

    // ──────────────────────────────────────────────
    // 3. color()
    // ──────────────────────────────────────────────
    public function color(): string
    {
        return match ($this) {
            self::Queued, self::Skipped => 'gray',
            self::Capturing => 'info',
            self::InReview => 'warning',
            self::Published => 'success',
            self::Failed => 'danger',
        };
    }
}
