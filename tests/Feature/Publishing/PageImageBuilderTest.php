<?php

/**
 * PageImageBuilderTest
 *
 * Page tiles and the card image (spec 002, FR-015): the band maths, the
 * id-based paths, the files on the public disk, and the script input.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. test_tiles_cover_the_page_top_to_bottom
 * 2. test_it_stores_tiles_and_a_card_per_device
 * 3. test_the_card_comes_from_the_first_captured_device
 * 4. test_no_master_path_reaches_the_output
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Publishing;

use App\Enums\Device;
use App\Models\Capture;
use App\Models\Page;
use App\Services\Publishing\PageImageBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PageImageBuilderTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array<string, mixed>> script inputs seen by the fake */
    private array $inputs = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('masters');
        Storage::fake('public');
        config(['uigarage.publishing.tile_height' => 3000]);

        // Fake script: "writes" every output file and records its input.
        Process::fake(function ($process) {
            $input = json_decode((string) $process->input, true);
            $this->inputs[] = $input;
            foreach ($input['crops'] as $crop) {
                foreach ($crop['outputs'] as $output) {
                    file_put_contents($output['path'], 'webp');
                }
            }

            return Process::result(output: '{"outputs":[]}');
        });
    }

    private function capture(Page $page, Device $device, int $cssWidth, int $cssHeight): void
    {
        $path = "sites/{$page->website_id}/pages/{$page->id}/captures/{$device->value}/master.png";
        Storage::disk('masters')->put($path, 'png');
        Capture::factory()->for($page)->create([
            'device' => $device,
            'master_path' => $path,
            'css_width' => $cssWidth,
            'width' => $cssWidth * 2,
            'height' => $cssHeight * 2,
            'density' => 2,
        ]);
    }

    // ──────────────────────────────────────────────
    // 1. Band maths
    // ──────────────────────────────────────────────
    public function test_tiles_cover_the_page_top_to_bottom(): void
    {
        $tiles = app(PageImageBuilder::class)->tileBoxes(7200);

        $this->assertSame([
            ['top' => 0, 'height' => 3000],
            ['top' => 3000, 'height' => 3000],
            ['top' => 6000, 'height' => 1200],
        ], $tiles);
        $this->assertSame([['top' => 0, 'height' => 900]], app(PageImageBuilder::class)->tileBoxes(900));
    }

    // ──────────────────────────────────────────────
    // 2. Files and shape
    // ──────────────────────────────────────────────
    public function test_it_stores_tiles_and_a_card_per_device(): void
    {
        // Arrange
        $page = Page::factory()->approved()->create();
        $this->capture($page, Device::Desktop, 1440, 7200);
        $this->capture($page, Device::Mobile, 390, 2000);

        // Act
        $images = app(PageImageBuilder::class)->build($page);

        // Assert
        $base = "sites/{$page->website_id}/pages/{$page->id}";
        $this->assertSame(1440, $images['desktop']['width']);
        $this->assertSame(7200, $images['desktop']['height']);
        $this->assertCount(3, $images['desktop']['tiles']);
        $this->assertSame("{$base}/tiles/desktop-2.webp", $images['desktop']['tiles'][2]['path']);
        $this->assertSame("{$base}/card.webp", $images['desktop']['card']);
        $this->assertArrayNotHasKey('card', $images['mobile']);
        $this->assertCount(1, $images['mobile']['tiles']);
        Storage::disk('public')->assertExists("{$base}/tiles/desktop-0.webp");
        Storage::disk('public')->assertExists("{$base}/tiles/mobile-0.webp");
        Storage::disk('public')->assertExists("{$base}/card.webp");

        // Spec 004: tiles and card are clean, no pattern and no badge.
        $desktop = $this->inputs[0];
        $this->assertFalse($desktop['crops'][0]['outputs'][0]['pattern']);
        $this->assertFalse($desktop['crops'][0]['outputs'][0]['badge']);
        $this->assertSame(1440, $desktop['crops'][0]['outputs'][0]['width']);
        $card = collect($desktop['crops'])->firstWhere('key', 'card');
        $this->assertSame(['x' => 0, 'y' => 0, 'width' => 1440, 'height' => 1080], $card['box']);
        $this->assertFalse($card['outputs'][0]['pattern']);
        $this->assertFalse($card['outputs'][0]['badge']);
    }

    // ──────────────────────────────────────────────
    // 3. Card device
    // ──────────────────────────────────────────────
    public function test_the_card_comes_from_the_first_captured_device(): void
    {
        $page = Page::factory()->approved()->create();
        $this->capture($page, Device::Mobile, 390, 2000);

        $images = app(PageImageBuilder::class)->build($page);

        $this->assertArrayHasKey('card', $images['mobile']);
    }

    // ──────────────────────────────────────────────
    // 4. No master paths
    // ──────────────────────────────────────────────
    public function test_no_master_path_reaches_the_output(): void
    {
        $page = Page::factory()->approved()->create();
        $this->capture($page, Device::Desktop, 1440, 900);

        $images = app(PageImageBuilder::class)->build($page);

        $this->assertStringNotContainsString('master', (string) json_encode($images));
        $this->assertStringNotContainsString('captures', (string) json_encode($images));
    }
}
