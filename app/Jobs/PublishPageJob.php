<?php

/**
 * PublishPageJob
 *
 * The only code that publishes. It builds the public images of an
 * approved page (section crops, page tiles and the card), then marks
 * the page, its visible sections and, the first time, its website as
 * published. A website the station is about to capture or is capturing
 * keeps its status, so a retake is never lost.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings  - queue, tries, backoff
 * 2. handle()  - guard, build images, publish in one transaction, save a version, rebuild the style guide
 * 3. failed()  - keep the page approved and save the reason
 * ---------------------------------------------------------
 *
 * @see App\Services\Publishing\SectionImageBuilder
 * @see App\Services\Publishing\PageImageBuilder
 * @see constitution principle VI "Nothing publishes without review"
 */

namespace App\Jobs;

use App\Enums\CaptureStep;
use App\Enums\FailureReason;
use App\Enums\PageStatus;
use App\Enums\WebsiteStatus;
use App\Models\Page;
use App\Services\PublicSite\PublicUrlsChanged;
use App\Services\Publishing\PageImageBuilder;
use App\Services\Publishing\SectionImageBuilder;
use App\Services\Versions\PageVersions;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class PublishPageJob implements ShouldQueue
{
    use Queueable;

    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    public int $tries = 3;

    /** @var list<int> seconds between tries */
    public array $backoff = [60, 300];

    public int $timeout = 900;

    public function __construct(public int $pageId)
    {
        $this->onQueue('publish');
    }

    // ──────────────────────────────────────────────
    // 2. handle()
    // ──────────────────────────────────────────────
    // Images first, database second: a page only gets published_at once
    // every image it shows exists. A retry rebuilds the same paths, so it
    // never duplicates files.
    public function handle(SectionImageBuilder $builder, PageImageBuilder $pageImages): void
    {
        $page = Page::query()->with(['sections', 'website'])->find($this->pageId);

        if ($page === null || $page->status !== PageStatus::Approved) {
            Log::info('PublishPageJob skipped: page is not approved', ['page_id' => $this->pageId]);

            return;
        }

        $images = $builder->build($page);
        $tiles = $pageImages->build($page);

        DB::transaction(function () use ($page, $images, $tiles) {
            $now = now();

            foreach ($page->sections as $section) {
                if ($section->is_hidden) {
                    continue;
                }

                $section->images = $images[$section->id] ?? null;
                $section->published_at = $now;
                $section->save();
            }

            $page->images = $tiles;
            $page->status = PageStatus::Published;
            $page->published_at = $now;
            $page->failed_step = null;
            $page->failure_reason = null;
            $page->failure_message = null;
            $page->save();

            $website = $page->website;
            if ($website->published_at === null) {
                $website->published_at = $now;
            }
            // A website waiting for the station (a retake) or being captured
            // keeps that status. Overwriting it lost retakes: the station
            // only claims queued websites, and refuses results for a
            // website that is no longer "capturing".
            if (! in_array($website->status, [WebsiteStatus::Queued, WebsiteStatus::Capturing], true)) {
                $website->status = WebsiteStatus::Published;
            }
            $website->save();
        });

        // Each published state is kept, so a recapture a year later never
        // loses the old pictures (spec 010).
        app(PageVersions::class)->record($page->fresh(['captures', 'sections']));

        // The site's style guide reads every published page, so it is
        // rebuilt once this one is live (spec 006).
        BuildStyleGuideJob::dispatch($page->website_id);

        // Search engines hear about the new page right away (spec 011).
        app(PublicUrlsChanged::class)->forPage($page);
    }

    // ──────────────────────────────────────────────
    // 3. failed()
    // ──────────────────────────────────────────────
    // The page stays approved, so an editor can retry from the admin. The
    // reason is saved on the row and logged with context, never silently.
    public function failed(Throwable $exception): void
    {
        Log::error('PublishPageJob failed', ['page_id' => $this->pageId, 'error' => $exception->getMessage()]);

        $page = Page::find($this->pageId);
        if ($page === null) {
            return;
        }

        $page->failed_step = CaptureStep::Publish;
        $page->failure_reason = FailureReason::PublishFailed;
        $page->failure_message = mb_substr($exception->getMessage(), 0, 1000);
        $page->save();
    }
}
