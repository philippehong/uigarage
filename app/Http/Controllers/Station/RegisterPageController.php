<?php

/**
 * RegisterPageController
 *
 * POST /api/station/websites/{website}/pages - records a page the station
 * found. Returns the existing page when the path is already known, so the
 * station can call it on every run.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke() - find or create the page, 201 when new
 * ---------------------------------------------------------
 */

namespace App\Http\Controllers\Station;

use App\Enums\PageStatus;
use App\Http\Middleware\AuthenticateStation;
use App\Http\Requests\Station\RegisterPageRequest;
use App\Models\Page;
use App\Models\Website;
use App\Support\SlugAllocator;
use Illuminate\Http\JsonResponse;

class RegisterPageController extends StationController
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    public function __invoke(RegisterPageRequest $request, Website $website): JsonResponse
    {
        $this->ensureClaimedBy($website, AuthenticateStation::station($request));

        $path = $request->normalisedPath();
        $page = $website->pages()->where('path', $path)->first();
        $created = false;

        if ($page === null) {
            $page = new Page([
                'url' => "https://{$website->domain}".($path === '/' ? '/' : $path),
                'path' => $path,
                'slug' => SlugAllocator::forPagePath($website->id, $path),
            ]);
            $page->website()->associate($website);
            $page->status = PageStatus::Capturing;
            $page->save();
            $created = true;
        }

        return response()->json([
            'id' => $page->id,
            'url' => $page->url,
            'path' => $page->path,
            'slug' => $page->slug,
        ], $created ? 201 : 200);
    }
}
