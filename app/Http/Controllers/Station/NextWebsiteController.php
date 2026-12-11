<?php

/**
 * NextWebsiteController
 *
 * POST /api/station/next - gives the calling station its next website.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke() - 204 when there is no work, else the website, its pages
 *                 and the lessons learned from review
 * ---------------------------------------------------------
 *
 * @see App\Services\Station\StationClaimer - the claim logic
 */

namespace App\Http\Controllers\Station;

use App\Enums\PageStatus;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateStation;
use App\Models\Page;
use App\Services\Station\CaptureLessons;
use App\Services\Station\StationClaimer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class NextWebsiteController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    // Only pages that still need a capture are sent, so a reclaimed website
    // does not redo pages that already reached review.
    public function __invoke(Request $request, StationClaimer $claimer, CaptureLessons $lessons): JsonResponse|Response
    {
        $website = $claimer->claimNext(AuthenticateStation::station($request));

        if ($website === null) {
            return response()->noContent();
        }

        $pages = $website->pages()
            ->whereIn('status', [PageStatus::Queued, PageStatus::Capturing, PageStatus::Failed])
            ->orderBy('id')
            ->get()
            ->map(fn (Page $page) => ['id' => $page->id, 'url' => $page->url, 'path' => $page->path])
            ->values();

        $capturedPaths = $website->pages()
            ->whereIn('status', [PageStatus::InReview, PageStatus::Approved, PageStatus::Published, PageStatus::Rejected])
            ->orderBy('id')
            ->pluck('path')
            ->all();

        return response()->json([
            'website' => ['id' => $website->id, 'domain' => $website->domain, 'name' => $website->name],
            'pages' => $pages,
            // A website that already has captured pages is a retake: the
            // station captures the listed pages only, and never touches
            // pages an editor is reviewing (PageReviewService::retake()).
            // "Find new pages" (find_new_pages) lets it look at the menu
            // again; skip_paths keeps it away from the pages we have.
            'only_listed' => ! $website->find_new_pages && $capturedPaths !== [],
            'skip_paths' => $capturedPaths,
            // Editor corrections and rejections, applied by the station on
            // this capture (CaptureLessons).
            'lessons' => $lessons->for($website),
        ]);
    }
}
