<?php

/**
 * MasterImageController
 *
 * Streams a page's clean HD master to the review screen. Masters live on a
 * private disk, so this route is the only way to see one, and only admin
 * users (editors and admins with a verified email) may use it.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke() - check the role, find the capture, stream the file
 * ---------------------------------------------------------
 *
 * @see App\Filament\Resources\Pages\Pages\ReviewPage - the only caller
 * @see config/uigarage.php publishing.masters_disk   - where masters are kept
 */

namespace App\Http\Controllers\Admin;

use App\Enums\Device;
use App\Http\Controllers\Controller;
use App\Models\Page;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MasterImageController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    // Members get 403, even Pro ones: clean masters are for review only.
    // The response is private so no shared cache ever keeps a copy.
    public function __invoke(Request $request, Page $page, Device $device): StreamedResponse
    {
        $user = $request->user();

        abort_unless($user !== null && $user->role->canUseAdmin() && $user->hasVerifiedEmail(), 403);

        $capture = $page->captures()->where('device', $device)->first();
        $disk = Storage::disk((string) config('uigarage.publishing.masters_disk'));

        abort_if($capture === null || ! $disk->exists($capture->master_path), 404);

        return $disk->response($capture->master_path, null, [
            'Cache-Control' => 'private, max-age=600',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
