<?php

/**
 * FetchWebsiteIconJob
 *
 * Fetches one website's icon in the background. Dispatched when the
 * station finishes a website, so the icon is ready by the time an editor
 * reviews it. Runs on the default queue.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings - tries and backoff
 * 2. handle() - fetch and store the icon
 * 3. failed() - log with context; the site keeps its letter fallback
 * ---------------------------------------------------------
 *
 * @see App\Services\Websites\WebsiteIconFetcher
 */

namespace App\Jobs;

use App\Models\Website;
use App\Services\Websites\WebsiteIconFetcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class FetchWebsiteIconJob implements ShouldQueue
{
    use Queueable;

    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    public int $tries = 2;

    /** @var list<int> seconds between tries */
    public array $backoff = [300];

    public function __construct(public readonly int $websiteId) {}

    // ──────────────────────────────────────────────
    // 2. handle()
    // ──────────────────────────────────────────────
    public function handle(WebsiteIconFetcher $fetcher): void
    {
        $website = Website::query()->find($this->websiteId);

        if ($website !== null) {
            $fetcher->fetch($website);
        }
    }

    // ──────────────────────────────────────────────
    // 3. failed()
    // ──────────────────────────────────────────────
    public function failed(Throwable $exception): void
    {
        Log::warning('FetchWebsiteIconJob failed', ['website_id' => $this->websiteId, 'error' => $exception->getMessage()]);
    }
}
