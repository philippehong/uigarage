<?php

/**
 * SectionImageBuilder
 *
 * Builds the public, watermarked WebP images of every visible section of a
 * page, from the private masters, and stores them on the public disk.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. build()        - per device: copy master to temp, run the script, store
 * 2. publicPath()   - id-based public path for one image
 * ---------------------------------------------------------
 *
 * @see specs/001-first-real-slice/contracts/publish-images-script.md
 * @see App\Jobs\PublishPageJob - the caller
 * @see App\Services\Publishing\MasterImageScript - temp copy, script, storage
 */

namespace App\Services\Publishing;

use App\Enums\Device;
use App\Models\Capture;
use App\Models\Page;
use App\Models\Section;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class SectionImageBuilder
{
    public function __construct(private readonly MasterImageScript $script) {}

    // ──────────────────────────────────────────────
    // 1. build()
    // ──────────────────────────────────────────────
    // Returns the new `images` value for each section id. Nothing is
    // written to the database here, so the job decides when to publish.
    /** @return array<int, array<string, array<string, string>>> section id => device => size => path */
    public function build(Page $page): array
    {
        $page->loadMissing(['captures', 'sections']);
        $sections = $page->sections->filter(fn (Section $section) => $section->isPublishable());
        $images = [];
        $tempDir = storage_path('app/tmp/publish-'.$page->id.'-'.Str::random(6));
        File::ensureDirectoryExists($tempDir);

        try {
            foreach (Device::cases() as $device) {
                $capture = $page->captures->first(fn (Capture $capture) => $capture->device === $device);
                $onDevice = $sections->filter(fn (Section $section) => $section->box($device) !== null);

                if ($capture === null || $onDevice->isEmpty()) {
                    continue;
                }

                $masterPath = $this->script->copyMaster($capture, $tempDir);

                $crops = $onDevice->map(fn (Section $section) => [
                    'key' => "{$section->id}|{$device->value}",
                    'box' => $section->box($device),
                    'outputs' => collect(config()->array('uigarage.publishing.sizes'))->map(fn (array $size, string $name) => [
                        'name' => $name,
                        'width' => $size['width'],
                        'pattern' => $size['pattern'],
                        'badge' => (bool) config('uigarage.publishing.badge'),
                        'path' => "{$tempDir}/{$section->id}-{$device->value}-{$name}.webp",
                    ])->values()->all(),
                ])->values()->all();

                $this->script->run([
                    'master' => $masterPath,
                    'density' => $capture->density,
                    'watermark' => config('uigarage.publishing.watermark'),
                    'crops' => $crops,
                ]);

                // Copy every output to the public disk under an id-based path.
                foreach ($crops as $crop) {
                    [$sectionId] = explode('|', $crop['key']);

                    foreach ($crop['outputs'] as $output) {
                        $target = $this->publicPath($page, (int) $sectionId, $device, $output['name']);
                        $this->script->store($output['path'], $target);

                        $images[(int) $sectionId][$device->value][$output['name']] = $target;
                    }
                }
            }
        } finally {
            File::deleteDirectory($tempDir);
        }

        return $images;
    }

    // ──────────────────────────────────────────────
    // 2. publicPath()
    // ──────────────────────────────────────────────
    // Ids, not slugs, so a renamed slug never moves a file (tech spec).
    private function publicPath(Page $page, int $sectionId, Device $device, string $size): string
    {
        return "sites/{$page->website_id}/pages/{$page->id}/sections/{$sectionId}/{$device->value}-{$size}.webp";
    }
}
