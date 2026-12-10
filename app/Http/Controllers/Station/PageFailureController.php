<?php

/**
 * PageFailureController
 *
 * POST /api/station/pages/{page}/failure - records why a page could not be
 * captured. The page stays out of review and shows the reason in the admin.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke() - guard state, save step, reason and message
 * ---------------------------------------------------------
 */

namespace App\Http\Controllers\Station;

use App\Enums\CaptureStep;
use App\Enums\FailureReason;
use App\Enums\PageStatus;
use App\Http\Middleware\AuthenticateStation;
use App\Http\Requests\Station\PageFailureRequest;
use App\Models\Page;
use Illuminate\Http\JsonResponse;

class PageFailureController extends StationController
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    public function __invoke(PageFailureRequest $request, Page $page): JsonResponse
    {
        $this->ensurePageOpen($page, AuthenticateStation::station($request));

        $page->status = PageStatus::Failed;
        $page->failed_step = CaptureStep::from((string) $request->validated('step'));
        $page->failure_reason = FailureReason::from((string) $request->validated('reason'));
        $page->failure_message = $request->validated('message');
        $page->save();

        return response()->json(['page_id' => $page->id, 'status' => $page->status->value]);
    }
}
