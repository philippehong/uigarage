<?php

/**
 * WriteDescriptionsJob
 *
 * Writes the AI descriptions of one website and its pages in the
 * background. Dispatched when the station finishes a website, so the text
 * is waiting in review. Runs on the default queue.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings - tries and backoff
 * 2. handle() - write the empty descriptions
 * 3. failed() - log with context; the built TLDR keeps showing
 * ---------------------------------------------------------
 *
 * @see App\Services\Descriptions\DescriptionWriter
 */

namespace App\Jobs;

use App\Models\Website;
use App\Services\Descriptions\DescriptionWriter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class WriteDescriptionsJob implements ShouldQueue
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
    public function handle(DescriptionWriter $writer): void
    {
        $website = Website::query()->find($this->websiteId);

        if ($website !== null) {
            $writer->write($website);
        }
    }

    // ──────────────────────────────────────────────
    // 3. failed()
    // ──────────────────────────────────────────────
    public function failed(Throwable $exception): void
    {
        Log::warning('WriteDescriptionsJob failed', ['website_id' => $this->websiteId, 'error' => $exception->getMessage()]);
    }
}
