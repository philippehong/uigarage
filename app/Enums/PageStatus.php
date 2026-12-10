<?php

/**
 * PageStatus
 *
 * Where a page is in the pipeline. Only the publish job may move a page to
 * published, and only from approved (constitution principle VI).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Cases                  - queued .. rejected
 * 2. acceptsStationWrites() - can the station still (re)post this page?
 * 3. label() / color()      - admin display
 * ---------------------------------------------------------
 *
 * @see specs/001-first-real-slice/data-model.md - allowed transitions
 */

namespace App\Enums;

enum PageStatus: string
{
    // ──────────────────────────────────────────────
    // 1. Cases
    // ──────────────────────────────────────────────
    case Queued = 'queued';
    case Capturing = 'capturing';
    case InReview = 'in_review';
    case Approved = 'approved';
    case Published = 'published';
    case Failed = 'failed';
    case Rejected = 'rejected';

    // ──────────────────────────────────────────────
    // 2. acceptsStationWrites()
    // ──────────────────────────────────────────────
    // A late retry from the station must never overwrite work an editor
    // already reviewed, so approved, published and rejected pages are
    // closed to the station.
    public function acceptsStationWrites(): bool
    {
        return in_array($this, [self::Queued, self::Capturing, self::InReview, self::Failed], true);
    }

    // ──────────────────────────────────────────────
    // 3. label() / color()
    // ──────────────────────────────────────────────
    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Queued',
            self::Capturing => 'Capturing',
            self::InReview => 'In review',
            self::Approved => 'Approved',
            self::Published => 'Published',
            self::Failed => 'Failed',
            self::Rejected => 'Rejected',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Queued => 'gray',
            self::Capturing => 'info',
            self::InReview => 'warning',
            self::Approved, self::Published => 'success',
            self::Failed, self::Rejected => 'danger',
        };
    }
}
