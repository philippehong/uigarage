<?php

/**
 * CleanImages
 *
 * Full-resolution images (spec 009, US5; free since spec 011): a section
 * at the master's full resolution, either clean (Copy prompt, MCP) or
 * with the "Found on UI Garage" footer (the Download button), and the
 * full page as the master itself.
 *
 * They live on the private masters disk, never the public one, so the
 * only way to them is a throttled download route or a signed MCP link.
 * A section's clean file is made the first time someone asks for it,
 * then kept. Its name carries a fingerprint of the cut and the capture,
 * so a recut or recapture makes a new file instead of serving a stale one.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. sectionPath() - path of the clean or credited section image, built if missing
 * 2. pageCapture() - the capture (master PNG) of a page on one device
 * 3. build()       - run the image script once for one crop
 * 4. fingerprint() - short hash of the box and the capture
 * ---------------------------------------------------------
 *
 * @see App\Http\Controllers\Downloads\CleanDownloadController - Pro downloads
 * @see App\Http\Controllers\Mcp\McpImageController           - MCP image links
 * @see App\Services\Publishing\MasterImageScript              - temp master copy, script
 */

namespace App\Services\Downloads;

use App\Enums\Device;
use App\Exceptions\PublishImagesException;
use App\Models\Capture;
use App\Models\Page;
use App\Models\Section;
use App\Services\Publishing\MasterImageScript;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CleanImages
{
    public function __construct(private readonly MasterImageScript $script) {}

    // ──────────────────────────────────────────────
    // 1. sectionPath()
    // ──────────────────────────────────────────────
    // Null when the section was not captured on that device (no box or no
    // master). The caller answers 404 then.
    public function sectionPath(Section $section, Device $device, bool $withFooter = false): ?string
    {
        $section->loadMissing('page.captures');
        $box = $section->box($device);
        $capture = $this->pageCapture($section->page, $device);

        if ($box === null || $capture === null) {
            return null;
        }

        // Clean and credited files live side by side, so each is made once.
        $folder = $withFooter ? 'hd' : 'clean';
        $path = "{$folder}/sections/{$section->id}/{$device->value}-{$this->fingerprint($box, $capture)}.avif";

        if (! $this->disk()->exists($path)) {
            $this->build($capture, $box, $path, $withFooter ? 'footer' : 'none');
        }

        return $path;
    }

    // ──────────────────────────────────────────────
    // 2. pageCapture()
    // ──────────────────────────────────────────────
    // The master PNG is already the clean, full-resolution full page, so
    // the full-page download streams it as it is.
    public function pageCapture(Page $page, Device $device): ?Capture
    {
        $page->loadMissing('captures');
        $capture = $page->captures->first(fn (Capture $capture) => $capture->device === $device);

        return $capture !== null && $this->disk()->exists($capture->master_path) ? $capture : null;
    }

    public function disk(): Filesystem
    {
        return Storage::disk((string) config('uigarage.publishing.masters_disk'));
    }

    // ──────────────────────────────────────────────
    // 3. build()
    // ──────────────────────────────────────────────
    // Asking for the master's own width means "never resize": the script
    // never upscales, so the crop keeps every pixel. Mark "none" leaves the
    // footer off; "footer" adds the credit bar under the picture.
    /** @param array{x: int|float, y: int|float, width: int|float, height: int|float} $box */
    private function build(Capture $capture, array $box, string $target, string $mark): void
    {
        $tempDir = storage_path('app/tmp/clean-'.Str::random(8));
        File::ensureDirectoryExists($tempDir);

        try {
            $output = "{$tempDir}/clean.avif";
            $this->script->run([
                'master' => $this->script->copyMaster($capture, $tempDir),
                'density' => $capture->density,
                'footer' => config('uigarage.publishing.footer'),
                'crops' => [[
                    'key' => 'clean',
                    'box' => $box,
                    'outputs' => [['name' => 'clean', 'width' => $capture->width, 'mark' => $mark, 'path' => $output]],
                ]],
            ]);

            if (! File::exists($output) || ! $this->disk()->put($target, File::get($output))) {
                throw new PublishImagesException("Could not store {$target}.");
            }
        } finally {
            File::deleteDirectory($tempDir);
        }
    }

    // ──────────────────────────────────────────────
    // 4. fingerprint()
    // ──────────────────────────────────────────────
    /** @param array<string, int|float> $box */
    private function fingerprint(array $box, Capture $capture): string
    {
        return substr(sha1((string) json_encode([$box, $capture->master_path, $capture->captured_at->getTimestamp(), $capture->width])), 0, 12);
    }
}
