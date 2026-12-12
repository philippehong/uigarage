<?php

/**
 * CleanDownloadController
 *
 * Full-resolution downloads (spec 009, US5). Free for everyone since
 * spec 011 (Philippe, 2026-12-12), throttled per IP by the `downloads`
 * rate limiter.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. section()      - one section on one device with the credit footer
 *                     (the browser turns it into a PNG)
 * 1b. cleanSection() - the same without the footer, for Copy prompt
 * 2. page()    - the full page on one device: the master PNG as a file
 * 3. visibleSection() / visiblePage() - public items only
 * ---------------------------------------------------------
 *
 * @see App\Services\Downloads\CleanImages
 * @see resources/js/components/public/download-image-button.tsx
 * @see resources/js/components/public/full-page-download-button.tsx
 */

namespace App\Http\Controllers\Downloads;

use App\Enums\Device;
use App\Exceptions\PublishImagesException;
use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\Section;
use App\Services\Downloads\CleanImages;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CleanDownloadController extends Controller
{
    public function __construct(private readonly CleanImages $images) {}

    // ──────────────────────────────────────────────
    // 1. section()
    // ──────────────────────────────────────────────
    // The first request for a section makes the file (a second or two),
    // later ones stream the stored copy.
    public function section(int $section, string $device): StreamedResponse
    {
        return $this->sectionImage($section, $device, withFooter: true);
    }

    // ──────────────────────────────────────────────
    // 1b. cleanSection()
    // ──────────────────────────────────────────────
    // No credit bar: this one feeds Copy prompt's "Copy image", which is
    // pasted into an AI chat (spec 011, FR-001).
    public function cleanSection(int $section, string $device): StreamedResponse
    {
        return $this->sectionImage($section, $device, withFooter: false);
    }

    private function sectionImage(int $section, string $device, bool $withFooter): StreamedResponse
    {
        $found = $this->visibleSection($section);
        $deviceEnum = Device::tryFrom($device) ?? abort(404);

        try {
            $path = $this->images->sectionPath($found, $deviceEnum, $withFooter);
        } catch (PublishImagesException $exception) {
            Log::warning('Clean section image failed', ['section_id' => $found->id, 'device' => $device, 'error' => $exception->getMessage()]);
            abort(503, 'The image could not be made. Try again.');
        }

        abort_if($path === null, 404);

        return $this->images->disk()->response($path, null, [
            'Content-Type' => 'image/avif',
            'Cache-Control' => 'public, max-age=3600',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    // ──────────────────────────────────────────────
    // 2. page()
    // ──────────────────────────────────────────────
    // Sent as an attachment named like the free download
    // ("stripe-pricing-desktop.png"), so the browser saves it at once.
    public function page(int $page, string $device): StreamedResponse
    {
        $found = $this->visiblePage($page);
        $deviceEnum = Device::tryFrom($device) ?? abort(404);
        $capture = $this->images->pageCapture($found, $deviceEnum) ?? abort(404);

        $found->loadMissing('website');
        $name = Str::slug("{$found->website->name} {$found->slug} {$deviceEnum->value}").'.png';

        return $this->images->disk()->download($capture->master_path, $name, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    // ──────────────────────────────────────────────
    // 3. visibleSection() / visiblePage()
    // ──────────────────────────────────────────────
    // Same rule as the public site: a page in review or a hidden section
    // is 404 for everyone.
    private function visibleSection(int $id): Section
    {
        return Section::query()
            ->publiclyVisible()
            ->whereHas('page', fn ($page) => $page->publiclyVisible())
            ->findOrFail($id);
    }

    private function visiblePage(int $id): Page
    {
        return Page::query()->publiclyVisible()->findOrFail($id);
    }
}
