<?php

/**
 * MasterUploadController
 *
 * POST /api/station/pages/{page}/masters/{device} - stores one HD master
 * on the private masters disk and records it as the page's capture.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke()    - keep the old file for a version, store the new one, upsert the capture row
 * 2. masterPath()  - id-based path, so renamed slugs never move files
 * ---------------------------------------------------------
 *
 * @see config/filesystems.php "masters" - private disk
 */

namespace App\Http\Controllers\Station;

use App\Enums\Device;
use App\Http\Middleware\AuthenticateStation;
use App\Http\Requests\Station\UploadMasterRequest;
use App\Models\Capture;
use App\Models\Page;
use App\Services\Versions\PageVersions;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class MasterUploadController extends StationController
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    public function __invoke(UploadMasterRequest $request, Page $page, string $device, PageVersions $versions): JsonResponse
    {
        $this->ensurePageOpen($page, AuthenticateStation::station($request));

        $deviceEnum = $request->device();
        $file = $request->file('master');

        // getimagesize reads only the PNG header, so a 50 MB master is
        // measured without loading its pixels into memory.
        $size = $file ? getimagesize($file->getRealPath()) : false;
        abort_if($size === false, 422, 'The master is not a readable PNG.');

        $path = $this->masterPath($page, $deviceEnum);

        // A published version may still need the old picture: copy it
        // before the new one overwrites it (spec 010).
        $previous = $page->captures()->where('device', $deviceEnum->value)->first();
        if ($previous !== null) {
            $versions->keepMaster($previous);
        }

        Storage::disk(config('uigarage.publishing.masters_disk'))->putFileAs(
            dirname($path),
            $file,
            basename($path),
        );

        $capture = Capture::query()->updateOrCreate(
            ['page_id' => $page->id, 'device' => $deviceEnum],
            [
                'master_path' => $path,
                'width' => $size[0],
                'height' => $size[1],
                'css_width' => (int) $request->integer('css_width'),
                'density' => (int) $request->integer('density'),
                'file_size' => $file->getSize(),
                'browser_version' => $request->input('browser_version'),
                'captured_at' => now(),
            ],
        );

        return response()->json([
            'capture_id' => $capture->id,
            'device' => $deviceEnum->value,
            'width' => $capture->width,
            'height' => $capture->height,
        ], 201);
    }

    // ──────────────────────────────────────────────
    // 2. masterPath()
    // ──────────────────────────────────────────────
    private function masterPath(Page $page, Device $device): string
    {
        return "sites/{$page->website_id}/pages/{$page->id}/captures/{$device->value}/master.png";
    }
}
