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

        $counts = $writer->write($page, $request->validated());

        return response()->json([
            'page_id' => $page->id,
            'status' => $page->status->value,
            'sections' => $counts['sections'],
            'low_confidence' => $counts['low_confidence'],
        ]);
    }
}
