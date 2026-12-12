<?php

/**
 * WebsiteFinishController
 *
 * POST /api/station/websites/{website}/finish - the station is done with a
 * website. It moves to review if any page made it, otherwise to failed.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke() - close unfinished pages, set the website status, queue the icon
 *                auto-fill (spec 006) and the AI descriptions
 * ---------------------------------------------------------
 */

namespace App\Http\Controllers\Station;

use App\Enums\CaptureStep;
use App\Enums\FailureReason;
use App\Enums\PageStatus;
use App\Enums\WebsiteStatus;
use App\Http\Middleware\AuthenticateStation;
use App\Jobs\AutofillWebsiteJob;
use App\Jobs\CategorizeFontsJob;
use App\Jobs\FetchWebsiteIconJob;
use App\Jobs\WriteDescriptionsJob;
use App\Models\Website;
use App\Services\Descriptions\DescriptionModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebsiteFinishController extends StationController
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    // Pages the station never reported on are marked failed (timeout), so
    // nothing is left looking "in progress" forever.
    public function __invoke(Request $request, Website $website, DescriptionModel $descriptions): JsonResponse
    {
        $this->ensureClaimedBy($website, AuthenticateStation::station($request));

        $website->pages()
            ->whereIn('status', [PageStatus::Queued, PageStatus::Capturing])
            ->update([
                'status' => PageStatus::Failed,
                'failed_step' => CaptureStep::Capture,
                'failure_reason' => FailureReason::Timeout,
                'failure_message' => 'The station finished without a result for this page.',
            ]);

        $anyReviewable = $website->pages()
            ->whereIn('status', [PageStatus::InReview, PageStatus::Approved, PageStatus::Published])
            ->exists();

        $website->status = $anyReviewable ? WebsiteStatus::InReview : WebsiteStatus::Failed;
        // "Find new pages" is a one-time request: the next run is a retake again.
        $website->find_new_pages = false;
        $website->save();

        // The server fetches the icon itself (a few small downloads), so the
        // station API stays unchanged. Only once: later runs keep the icon.
        if ($anyReviewable && $website->icon_checked_at === null) {
            FetchWebsiteIconJob::dispatch($website->id);
        }

        // Fill the review fields that are still empty (spec 006). Before the
        // TLDR job, so the site's own description wins over a written one.
        if ($anyReviewable) {
            AutofillWebsiteJob::dispatch($website->id);
            // Fonts the rules could not place (spec 012). Does nothing
            // unless the server has its own AI driver.
            CategorizeFontsJob::dispatch($website->id);
        }

        // Claude drafts the TLDRs for review. Off when no key is set.
        if ($anyReviewable && $descriptions->isConfigured()) {
            WriteDescriptionsJob::dispatch($website->id);
        }

        return response()->json(['website_id' => $website->id, 'status' => $website->status->value]);
    }
}
