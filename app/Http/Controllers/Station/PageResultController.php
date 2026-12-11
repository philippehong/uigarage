<?php

/**
 * PageResultController
 *
 * POST /api/station/pages/{page}/result - saves the sections and tags of a
 * captured page and puts it in the review queue.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke() - guard state, write, answer with counts
 * ---------------------------------------------------------
 *
 * @see App\Services\Station\StationResultWriter
 */

namespace App\Http\Controllers\Station;

use App\Http\Middleware\AuthenticateStation;
use App\Http\Requests\Station\PageResultRequest;
use App\Jobs\CheckSectionTypesJob;
use App\Jobs\FetchOgImageJob;
use App\Models\Page;
use App\Services\Station\StationResultWriter;
use Illuminate\Http\JsonResponse;

class PageResultController extends StationController
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    public function __invoke(PageResultRequest $request, Page $page, StationResultWriter $writer): JsonResponse
    {
        $this->ensurePageOpen($page, AuthenticateStation::station($request));

        $counts = $writer->write($page, $request->result());

        // The OG image copy is a download, so it runs after the write and
        // outside the station's request (spec 006 US6).
        FetchOgImageJob::dispatchIfNeeded($page);

        // The AI type check with the editor's past fixes as examples
        // (spec 008). Queued: it can take a minute, and it is off when no
        // command line AI is set.
        CheckSectionTypesJob::dispatchIfOn($page);

        return response()->json([
            'page_id' => $page->id,
            'status' => $page->status->value,
            'sections' => $counts['sections'],
            'low_confidence' => $counts['low_confidence'],
        ]);
    }
}
