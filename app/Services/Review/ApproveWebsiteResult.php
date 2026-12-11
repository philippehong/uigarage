<?php

/**
 * ApproveWebsiteResult
 *
 * What "Approve all pages" did on one website: which pages were approved
 * and which were skipped, with the reason for each (spec 004, US1).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __construct() - approved ids, skipped id => reason, missing industry
 * 2. summary()     - one line for the admin notification
 * ---------------------------------------------------------
 *
 * @see App\Services\Review\PageReviewService::approveWebsite()
 */

namespace App\Services\Review;

final readonly class ApproveWebsiteResult
{
    // ──────────────────────────────────────────────
    // 1. __construct()
    // ──────────────────────────────────────────────
    /**
     * @param  list<int>  $approved
     * @param  array<int, string>  $skipped
     */
    public function __construct(
        public array $approved,
        public array $skipped,
        public bool $missingIndustry,
    ) {}

    // ──────────────────────────────────────────────
    // 2. summary()
    // ──────────────────────────────────────────────
    public function summary(): string
    {
        if ($this->missingIndustry) {
            return 'Set the website industry first. No page was approved.';
        }

        $approved = count($this->approved);
        $line = $approved === 1 ? '1 page approved.' : "{$approved} pages approved.";

        if ($this->skipped !== []) {
            $ids = implode(', ', array_map(fn (int $id) => "#{$id}", array_keys($this->skipped)));
            $line .= ' Skipped (no page type): '.$ids.'.';
        }

        return $line;
    }
}
