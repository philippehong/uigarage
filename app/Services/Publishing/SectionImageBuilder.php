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
 * 2. runScript()    - call resources/node/publish-images.mjs
 * 3. publicPath()   - id-based public path for one image
 * ---------------------------------------------------------
 *
 * @see specs/001-first-real-slice/contracts/publish-images-script.md
 * @see App\Jobs\PublishPageJob - the caller
 */

namespace App\Services\Publishing;

use App\Enums\Device;
use App\Exceptions\PublishImagesException;
use App\Models\Capture;
use App\Models\Page;
use App\Models\Section;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SectionImageBuilder
{
    // ──────────────────────────────────────────────
    // 1. build()
    // ──────────────────────────────────────────────
    // Returns the new `images` value for each section id. Nothing is
    // written to the database here, so the job decides when to publish.
    /** @return array<int, array<string, array<string, string>>> section id => device => size => path */
    public function build(Page $page): array
    {
        $page->loadMissing(['captures', 'sections']);
        $sections = $page->sections->reject(fn (Section $section) => $section->is_hidden);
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

                // The master may live on object storage, so it is copied to
                // a local temp file the Node script can read.
                $masterPath = "{$tempDir}/{$device->value}.png";
                $stream = Storage::disk(config('uigarage.publishing.masters_disk'))->readStream($capture->master_path);
                if ($stream === null) {
                    throw new PublishImagesException("Master missing for {$device->value}.");
                }
                // Copy stream to stream so a 100 MB master never sits in memory.
                $local = fopen($masterPath, 'wb');
                if ($local === false) {
                    throw new PublishImagesException("Could not write a temp file for {$device->value}.");
                }
                stream_copy_to_stream($stream, $local);
                fclose($local);
                fclose($stream);

                $crops = $onDevice->map(fn (Section $section) => [
                    'key' => "{$section->id}|{$device->value}",
                    'box' => $section->box($device),
                    'outputs' => collect(config()->array('uigarage.publishing.sizes'))->map(fn (array $size, string $name) => [
                        'name' => $name,
                        'width' => $size['width'],
                        'pattern' => $size['pattern'],
                        'path' => "{$tempDir}/{$section->id}-{$device->value}-{$name}.webp",
                    ])->values()->all(),
                ])->values()->all();

                $this->runScript([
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
                        $stored = Storage::disk(config('uigarage.publishing.public_disk'))->put($target, File::get($output['path']), 'public');

                        if (! $stored) {
                            throw new PublishImagesException("Could not store {$target}.");
                        }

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
    // 2. runScript()
    // ──────────────────────────────────────────────
    /** @param array<string, mixed> $input */
    private function runScript(array $input): void
    {
        $result = Process::timeout((int) config('uigarage.publishing.timeout'))
            ->input((string) json_encode($input))
            ->run([config('uigarage.publishing.node_binary'), config('uigarage.publishing.script')]);

        if ($result->failed()) {
            $output = json_decode($result->output(), true);
            $message = is_array($output) && isset($output['error']) ? (string) $output['error'] : $result->errorOutput();

            throw new PublishImagesException('Image script failed: '.mb_substr($message, 0, 500));
        }
    }

    // ──────────────────────────────────────────────
    // 3. publicPath()
    // ──────────────────────────────────────────────
    // Ids, not slugs, so a renamed slug never moves a file (tech spec).
    private function publicPath(Page $page, int $sectionId, Device $device, string $size): string
    {
        return "sites/{$page->website_id}/pages/{$page->id}/sections/{$sectionId}/{$device->value}-{$size}.webp";
    }
}
