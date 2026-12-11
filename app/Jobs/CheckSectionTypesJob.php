<?php

/**
 * CheckSectionTypesJob
 *
 * Runs the AI type check on one page after the station saved it (spec
 * 008, story 3). Queued, because the command line AI can take a minute.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings         - one try, under the queue's retry_after
 * 2. dispatchIfOn()   - queue it only when the check is on
 * 3. handle()         - check the page
 * 4. failed()         - log it
 * ---------------------------------------------------------
 *
 * Dispatched by: App\Http\Controllers\Station\PageResultController
 *
 * @see App\Services\Learning\SectionTypeChecker
 */

namespace App\Jobs;

use App\Models\Page;
use App\Services\Learning\SectionTypeChecker;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class CheckSectionTypesJob implements ShouldQueue
{
    use Queueable;

    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    // Same limits as AutofillWebsiteJob: the AI call is cut off at 75 s,
    // under the 90 s retry_after, so it never runs twice.
    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(public readonly int $pageId) {}

    // ──────────────────────────────────────────────
    // 2. dispatchIfOn()
    // ──────────────────────────────────────────────
    public static function dispatchIfOn(Page $page): void
    {
        if (app(SectionTypeChecker::class)->isEnabled()) {
            self::dispatch($page->id);
        }
    }

    // ──────────────────────────────────────────────
    // 3. handle()
    // ──────────────────────────────────────────────
    public function handle(SectionTypeChecker $checker): void
    {
        $page = Page::query()->find($this->pageId);

        if ($page !== null) {
            $checker->check($page);
        }
    }

    // ──────────────────────────────────────────────
    // 4. failed()
    // ──────────────────────────────────────────────
    public function failed(Throwable $exception): void
    {
        Log::warning('CheckSectionTypesJob failed', ['page_id' => $this->pageId, 'error' => $exception->getMessage()]);
    }
}
