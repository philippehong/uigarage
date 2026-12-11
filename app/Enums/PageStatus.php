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
 * 4. tagsAreEditable()      - can an editor change tags and names?
 * 5. sectionsAreLocked()    - is the set of visible sections fixed?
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

    // ──────────────────────────────────────────────
    // 4. tagsAreEditable()
    // ──────────────────────────────────────────────
    // Tags, names and descriptions can be fixed at any time after capture,
    // also once a page is live: the public pages read them straight from
    // the database. Queued, capturing and failed pages have nothing to edit.
    public function tagsAreEditable(): bool
    {
        return in_array($this, [self::InReview, self::Approved, self::Published, self::Rejected], true);
    }

    // ──────────────────────────────────────────────
    // 5. sectionsAreLocked()
    // ──────────────────────────────────────────────
    // Publishing builds images for the visible sections only. Showing a
    // section again afterwards would show one with no image, so on an
    // approved or published page, rejecting sections needs Unpublish first.
    public function sectionsAreLocked(): bool
    {
        return in_array($this, [self::Approved, self::Published], true);
    }
}
