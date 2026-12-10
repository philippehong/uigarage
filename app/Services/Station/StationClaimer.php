<?php

/**
 * StationClaimer
 *
 * Hands the next website to a station. Only one station can get a given
 * website, and a website a station took but never finished is handed out
 * again after the claim timeout.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. claimNext()        - pick, lock and claim one website, or null
 * 2. ensureHomePage()   - every claimed website has at least its home page
 * ---------------------------------------------------------
 *
 * @see App\Http\Controllers\Station\NextWebsiteController - the caller
 * @see specs/001-first-real-slice/research.md section 4  - why lockForUpdate
 */

namespace App\Services\Station;

use App\Enums\PageStatus;
use App\Enums\WebsiteStatus;
use App\Models\Page;
use App\Models\Station;
use App\Models\Website;
use App\Support\SlugAllocator;
use Illuminate\Support\Facades\DB;

class StationClaimer
{
    // ──────────────────────────────────────────────
    // 1. claimNext()
    // ──────────────────────────────────────────────
    // Inside one transaction we read the oldest claimable website with a
    // row lock, so a second station asking at the same moment waits and
    // then sees it as already claimed.
    public function claimNext(Station $station): ?Website
    {
        $staleBefore = now()->subMinutes((int) config('uigarage.station.claim_timeout_minutes'));

        return DB::transaction(function () use ($station, $staleBefore) {
            $website = Website::query()
                ->where(function ($query) use ($staleBefore) {
                    $query->where('status', WebsiteStatus::Queued)
                        ->orWhere(fn ($stale) => $stale
                            ->where('status', WebsiteStatus::Capturing)
                            ->where('claimed_at', '<', $staleBefore));
                })
                ->orderBy('created_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($website === null) {
                return null;
            }

            $website->status = WebsiteStatus::Capturing;
            $website->claimed_by_station_id = $station->id;
            $website->claimed_at = now();
            $website->save();

            $this->ensureHomePage($website);

            // Pages the station still has to capture move to capturing, so
            // the admin sees them as in progress.
            $website->pages()
                ->whereIn('status', [PageStatus::Queued, PageStatus::Capturing])
                ->update(['status' => PageStatus::Capturing]);

            return $website;
        });
    }

    // ──────────────────────────────────────────────
    // 2. ensureHomePage()
    // ──────────────────────────────────────────────
    // A new website has no pages yet. The home page is always captured, so
    // we create it here and let the station discover the rest.
    private function ensureHomePage(Website $website): void
    {
        if ($website->pages()->where('path', '/')->exists()) {
            return;
        }

        $page = new Page([
            'url' => "https://{$website->domain}/",
            'path' => '/',
            'slug' => SlugAllocator::forPagePath($website->id, '/'),
        ]);
        $page->website()->associate($website);
        $page->save();
    }
}
