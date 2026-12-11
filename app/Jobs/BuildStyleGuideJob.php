<?php

/**
 * BuildStyleGuideJob
 *
 * Rebuilds one website's style guide (spec 006) after a page of it is
 * published or unpublished. Removes the guide when no page is left.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings  - queue, tries, one pending job per website
 * 2. handle()  - run the builder
 * 3. failed()  - log with context (the old guide stays)
 * ---------------------------------------------------------
 *
 * @see App\Services\StyleGuides\StyleGuideBuilder
 * @see App\Jobs\PublishPageJob - dispatches it after publishing
 * @see App\Services\Review\PageReviewService::unpublish() - dispatches it too
 */

namespace App\Jobs;

use App\Models\Website;
use App\Services\StyleGuides\StyleGuideBuilder;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class BuildStyleGuideJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    // Approving a whole website publishes many pages at once. Unique per
    // website means one rebuild waits in the queue, not one per page.
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public int $timeout = 600;

    public int $uniqueFor = 600;

    public function __construct(public int $websiteId)
    {
        $this->onQueue('publish');
    }

    public function uniqueId(): string
    {
        return (string) $this->websiteId;
    }

    // ──────────────────────────────────────────────
    // 2. handle()
    // ──────────────────────────────────────────────
    public function handle(StyleGuideBuilder $builder): void
    {
        $website = Website::find($this->websiteId);
        if ($website === null) {
            return;
        }

        $builder->build($website);
    }

    // ──────────────────────────────────────────────
    // 3. failed()
    // ──────────────────────────────────────────────
    public function failed(Throwable $exception): void
    {
        Log::error('BuildStyleGuideJob failed', ['website_id' => $this->websiteId, 'error' => $exception->getMessage()]);
    }
}
