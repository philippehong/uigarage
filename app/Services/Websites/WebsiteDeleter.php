<?php

/**
 * WebsiteDeleter
 *
 * Deletes a whole website from the library: its pages, sections,
 * captures, style guide, styles and font links (database cascades), every
 * public image under sites/{website} (page tiles, section crops, OG
 * copies, icon, style guide specimens) and every master screenshot.
 * Pages still queued for the station go with it, so the station gets
 * nothing more to capture for this site.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. delete()      - refuse while capturing, rows first, files after
 * 2. masterPaths() - the master screenshots of every page
 * ---------------------------------------------------------
 *
 * Used by: App\Filament\Actions\DeleteWebsiteAction
 *
 * @see App\Services\Pages\PageDeleter - the same for one page
 */

namespace App\Services\Websites;

use App\Enums\WebsiteStatus;
use App\Exceptions\InvalidPageTransitionException;
use App\Models\Capture;
use App\Models\Website;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class WebsiteDeleter
{
    // ──────────────────────────────────────────────
    // 1. delete()
    // ──────────────────────────────────────────────
    // A station mid-capture would keep posting pages for a website that is
    // gone, so the delete waits until it finishes. Rows go first, in a
    // transaction, so a failure leaves the site whole; a file left behind
    // is only wasted space.
    /** @return int how many pages were deleted */
    public function delete(Website $website): int
    {
        if ($website->status === WebsiteStatus::Capturing) {
            throw new InvalidPageTransitionException("The station is capturing {$website->name} right now. Delete it when the capture finishes.");
        }

        $pages = $website->pages()->count();
        $masters = $this->masterPaths($website);

        DB::transaction(fn () => $website->delete());

        Storage::disk((string) config('uigarage.publishing.public_disk'))->deleteDirectory("sites/{$website->id}");
        if ($masters !== []) {
            Storage::disk((string) config('uigarage.publishing.masters_disk'))->delete($masters);
        }

        Log::info('Website deleted from admin', ['website_id' => $website->id, 'domain' => $website->domain, 'pages' => $pages]);

        return $pages;
    }

    // ──────────────────────────────────────────────
    // 2. masterPaths()
    // ──────────────────────────────────────────────
    // Read before the delete, because the capture rows go with the pages.
    /** @return list<string> */
    private function masterPaths(Website $website): array
    {
        $paths = [];

        foreach (Capture::query()->whereIn('page_id', $website->pages()->select('id'))->pluck('master_path') as $path) {
            if (is_string($path) && $path !== '') {
                $paths[] = $path;
            }
        }

        return $paths;
    }
}
