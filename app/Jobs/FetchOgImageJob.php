<?php

/**
 * FetchOgImageJob
 *
 * Copies one page's Open Graph image in the background (spec 006, US6).
 * Dispatched after the station posts a page result whose OG address we
 * have not copied yet, and by the meta backfill command. Default queue.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings         - tries and backoff
 * 2. dispatchIfNeeded() - only when the address is new
 * 3. handle()         - fetch and store the copy
 * 4. failed()         - log with context; the page shows no social card
 * ---------------------------------------------------------
 *
 * @see App\Services\PageMeta\OgImageFetcher
 */

namespace App\Jobs;

use App\Models\Page;
use App\Services\PageMeta\OgImageFetcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class FetchOgImageJob implements ShouldQueue
{
    use Queueable;

    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    public int $tries = 2;

    /** @var list<int> seconds between tries */
    public array $backoff = [300];

    public function __construct(public readonly int $pageId) {}

    // ──────────────────────────────────────────────
    // 2. dispatchIfNeeded()
    // ──────────────────────────────────────────────
    // A retake with the same OG address costs nothing.
    public static function dispatchIfNeeded(Page $page): void
    {
        if (OgImageFetcher::needsFetch($page)) {
            self::dispatch($page->id);
        }
    }

    // ──────────────────────────────────────────────
    // 3. handle()
    // ──────────────────────────────────────────────
    public function handle(OgImageFetcher $fetcher): void
    {
        $page = Page::query()->find($this->pageId);

        if ($page !== null && OgImageFetcher::needsFetch($page)) {
            $fetcher->fetch($page);
        }
    }

    // ──────────────────────────────────────────────
    // 4. failed()
    // ──────────────────────────────────────────────
    public function failed(Throwable $exception): void
    {
        Log::warning('FetchOgImageJob failed', ['page_id' => $this->pageId, 'error' => $exception->getMessage()]);
    }
}
