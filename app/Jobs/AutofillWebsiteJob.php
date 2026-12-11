<?php

/**
 * AutofillWebsiteJob
 *
 * Fills one website's empty review fields in the background (spec 006):
 * description from meta tags, page types from rules, and industries,
 * styles and leftover page types from the AI command line tool when it is
 * on. Dispatched when the station finishes a website. Default queue.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings - tries, backoff, timeout under the queue's retry_after
 * 2. handle() - run the auto-fill
 * 3. failed() - log with context; the editor fills the fields by hand
 * ---------------------------------------------------------
 *
 * @see App\Services\Autofill\WebsiteAutofill
 */

namespace App\Jobs;

use App\Models\Website;
use App\Services\Autofill\WebsiteAutofill;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class AutofillWebsiteJob implements ShouldQueue
{
    use Queueable;

    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    // The AI call can take a minute. 85 s stays under the 90 s retry_after,
    // so the queue never hands the same job to a second worker.
    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(public readonly int $websiteId) {}

    // ──────────────────────────────────────────────
    // 2. handle()
    // ──────────────────────────────────────────────
    public function handle(WebsiteAutofill $autofill): void
    {
        $website = Website::query()->find($this->websiteId);

        if ($website !== null) {
            $autofill->run($website);
        }
    }

    // ──────────────────────────────────────────────
    // 3. failed()
    // ──────────────────────────────────────────────
    public function failed(Throwable $exception): void
    {
        Log::warning('AutofillWebsiteJob failed', ['website_id' => $this->websiteId, 'error' => $exception->getMessage()]);
    }
}
