<?php

/**
 * PageImageBuilder
 *
 * Builds the public, watermarked page tiles (the whole page cut in
 * full-width bands) and the 4:3 card image of a page, from its private
 * masters. Tiles and the card are plain crops for the same sharp script
 * the section images use, so no new image code is needed (spec 002, R1).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. build()       - per captured device: tiles, plus the card once
 * 2. tileBoxes()   - the bands that cover the page top to bottom
 * 3. cardDevice()  - desktop, else the first device captured
 * ---------------------------------------------------------
 *
 * @see specs/002-page-first-browsing/data-model.md - the returned shape
 * @see App\Services\Publishing\MasterImageScript   - temp copy, script, storage
 * @see App\Jobs\PublishPageJob                     - the caller
 */

namespace App\Services\Publishing;

use App\Enums\Device;
use App\Models\Capture;
use App\Models\Page;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class PageImageBuilder
{
    public function __construct(private readonly MasterImageScript $script) {}

    // ──────────────────────────────────────────────
    // 1. build()
    // ──────────────────────────────────────────────
    // Returns the new `pages.images` value. Nothing is written to the
    // database here, so the job decides when to publish. Paths use ids,
    // so a renamed slug never moves a file, and a rebuild overwrites the
    // same files instead of adding new ones.
    /** @return array<string, array{width: int, height: int, tiles: list<array{path: string, top: int, height: int}>, card?: string}> */
    public function build(Page $page): array
    {
        $page->loadMissing('captures');
        $images = [];
        $cardDevice = $this->cardDevice($page);
        $tempDir = storage_path('app/tmp/page-images-'.$page->id.'-'.Str::random(6));
        File::ensureDirectoryExists($tempDir);
        $base = "sites/{$page->website_id}/pages/{$page->id}";

        try {
            foreach (Device::cases() as $device) {
                $capture = $page->capture($device);
                if ($capture === null) {
                    continue;
                }

                $masterPath = $this->script->copyMaster($capture, $tempDir);
                $width = $capture->css_width;
                $height = $capture->cssHeight();
                $tiles = $this->tileBoxes($height);

                // One crop per tile at 1x (output width = CSS width). Clean:
                // no pattern and no badge on screen (spec 004, US4).
                $crops = [];
                foreach ($tiles as $index => $tile) {
                    $crops[] = [
                        'key' => "tile|{$index}",
                        'box' => ['x' => 0, 'y' => $tile['top'], 'width' => $width, 'height' => $tile['height']],
                        'outputs' => [[
                            'name' => "tile-{$index}",
                            'width' => $width,
                            'pattern' => false,
                            'badge' => (bool) config('uigarage.publishing.badge'),
                            'path' => "{$tempDir}/{$device->value}-tile-{$index}.webp",
                        ]],
                    ];
                }

                // The card: the top of the page at 4:3. A page shorter than
                // that is clamped by the script, which is fine for a card.
                if ($device === $cardDevice) {
                    $crops[] = [
                        'key' => 'card',
                        'box' => ['x' => 0, 'y' => 0, 'width' => $width, 'height' => (int) round($width * 0.75)],
                        'outputs' => [[
                            'name' => 'card',
                            'width' => (int) config('uigarage.publishing.card_width'),
                            'pattern' => false,
                            'badge' => (bool) config('uigarage.publishing.badge'),
                            'path' => "{$tempDir}/card.webp",
                        ]],
                    ];
                }

                $this->script->run([
                    'master' => $masterPath,
                    'density' => $capture->density,
                    'watermark' => config('uigarage.publishing.watermark'),
                    'crops' => $crops,
                ]);

                $stored = ['width' => $width, 'height' => $height, 'tiles' => []];
                foreach ($tiles as $index => $tile) {
                    $target = "{$base}/tiles/{$device->value}-{$index}.webp";
                    $this->script->store("{$tempDir}/{$device->value}-tile-{$index}.webp", $target);
                    $stored['tiles'][] = ['path' => $target, 'top' => $tile['top'], 'height' => $tile['height']];
                }

                if ($device === $cardDevice) {
                    $this->script->store("{$tempDir}/card.webp", "{$base}/card.webp");
                    $stored['card'] = "{$base}/card.webp";
                }

                $images[$device->value] = $stored;
            }
        } finally {
            File::deleteDirectory($tempDir);
        }

        return $images;
    }

    // ──────────────────────────────────────────────
    // 2. tileBoxes()
    // ──────────────────────────────────────────────
    // Bands of tile_height CSS px; the last one is shorter. Public so the
    // tests can check the maths without running the script.
    /** @return list<array{top: int, height: int}> */
    public function tileBoxes(int $height): array
    {
        $tileHeight = max(1, (int) config('uigarage.publishing.tile_height'));
        $tiles = [];

        for ($top = 0; $top < max(1, $height); $top += $tileHeight) {
            $tiles[] = ['top' => $top, 'height' => min($tileHeight, max(1, $height) - $top)];
        }

        return $tiles;
    }

    // ──────────────────────────────────────────────
    // 3. cardDevice()
    // ──────────────────────────────────────────────
    private function cardDevice(Page $page): ?Device
    {
        foreach (Device::cases() as $device) {
            if ($page->captures->contains(fn (Capture $capture) => $capture->device === $device)) {
                return $device;
            }
        }

        return null;
    }
}
