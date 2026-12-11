<?php

/**
 * WebsiteIconController
 *
 * POST /api/station/websites/{website}/icon - the station sends the site
 * icon it found on the home page (spec 004). It goes straight to the
 * public disk: an icon is a public brand mark, not a capture, so it has
 * no review step. A new capture replaces the old icon.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke() - store the PNG, remember its path
 * ---------------------------------------------------------
 */

namespace App\Http\Controllers\Station;

use App\Http\Middleware\AuthenticateStation;
use App\Http\Requests\Station\UploadIconRequest;
use App\Models\Website;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class WebsiteIconController extends StationController
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    // The id-based path never moves when the name or slug changes, and
    // re-uploading overwrites the same file.
    public function __invoke(UploadIconRequest $request, Website $website): JsonResponse
    {
        $this->ensureClaimedBy($website, AuthenticateStation::station($request));

        $path = "sites/{$website->id}/icon.png";
        Storage::disk((string) config('uigarage.publishing.public_disk'))
            ->putFileAs(dirname($path), $request->file('icon'), basename($path));

        $website->icon_path = $path;
        $website->save();

        return response()->json(['website_id' => $website->id, 'icon_path' => $path], 201);
    }
}
