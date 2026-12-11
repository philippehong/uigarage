<?php

/**
 * McpImageController
 *
 * Serves the signed image links that MCP answers carry (spec 009, US4,
 * FR-020). The `signed` middleware refuses an expired or edited link
 * with 403. Only public pages and visible sections are served, so an
 * image disappears from MCP the moment an editor hides it.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. section() - one section on one device, clean HD (CleanImages)
 * 2. page()    - a page card
 * 3. stream()  - read from the public disk with a cache header
 * ---------------------------------------------------------
 *
 * @see App\Mcp\Support\McpImageLinks - builds these links
 */

namespace App\Http\Controllers\Mcp;

use App\Enums\Device;
use App\Exceptions\PublishImagesException;
use App\Http\Controllers\Controller;
use App\Mcp\Support\McpImageLinks;
use App\Models\Page;
use App\Models\Section;
use App\Services\Downloads\CleanImages;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class McpImageController extends Controller
{
    public function __construct(private readonly CleanImages $cleanImages) {}

    // ──────────────────────────────────────────────
    // 1. section()
    // ──────────────────────────────────────────────
    // Clean HD (spec 009, FR-020): the same file Pro downloads, from
    // the private masters disk.
    public function section(int $section, string $device): StreamedResponse
    {
        $found = Section::query()
            ->publiclyVisible()
            ->whereHas('page', fn ($page) => $page->publiclyVisible())
            ->findOrFail($section);

        try {
            $path = $this->cleanImages->sectionPath($found, Device::tryFrom($device) ?? abort(404));
        } catch (PublishImagesException $exception) {
            Log::warning('Clean section image failed for MCP', ['section_id' => $found->id, 'device' => $device, 'error' => $exception->getMessage()]);
            abort(503);
        }
        abort_if($path === null, 404);

        return $this->cleanImages->disk()->response($path, null, [
            'Content-Type' => 'image/avif',
            'Cache-Control' => 'private, max-age=3600',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    // ──────────────────────────────────────────────
    // 2. page()
    // ──────────────────────────────────────────────
    public function page(int $page): StreamedResponse
    {
        $found = Page::query()->publiclyVisible()->findOrFail($page);

        return $this->stream(McpImageLinks::cardPath($found));
    }

    // ──────────────────────────────────────────────
    // 3. stream()
    // ──────────────────────────────────────────────
    // Private cache: the link is personal and expires, so shared caches
    // must not keep it.
    private function stream(?string $path): StreamedResponse
    {
        $disk = Storage::disk((string) config('uigarage.publishing.public_disk'));
        abort_if($path === null || ! $disk->exists($path), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'private, max-age=3600',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
