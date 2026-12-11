<?php

/**
 * StationController
 *
 * Shared guard for station API controllers: a station may only write to a
 * website it claimed and that is still being captured.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. ensureClaimedBy() - 409 unless this station holds the website
 * 2. ensurePageOpen()  - 409 when an editor already reviewed the page
 * ---------------------------------------------------------
 *
 * @see App\Enums\PageStatus::acceptsStationWrites()
 */

namespace App\Http\Controllers\Station;

use App\Enums\WebsiteStatus;
use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\Station;
use App\Models\Website;

abstract class StationController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. ensureClaimedBy()
    // ──────────────────────────────────────────────
    // Stops a second station, or a station retrying after its claim timed
    // out and was handed to someone else, from writing over that work.
    protected function ensureClaimedBy(Website $website, Station $station): void
    {
        abort_if(
            $website->status !== WebsiteStatus::Capturing || $website->claimed_by_station_id !== $station->id,
            409,
            'This website is not claimed by this station.',
        );
    }

    // ──────────────────────────────────────────────
    // 2. ensurePageOpen()
    // ──────────────────────────────────────────────
    // Constitution VI: reviewed work is never overwritten by the pipeline.
    protected function ensurePageOpen(Page $page, Station $station): void
    {
        $this->ensureClaimedBy($page->website, $station);

        abort_unless(
            $page->status->acceptsStationWrites(),
            409,
            'This page was already reviewed and cannot be changed by the station.',
        );
    }
}
