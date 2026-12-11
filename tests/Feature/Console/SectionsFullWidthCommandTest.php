<?php

/**
 * SectionsFullWidthCommandTest
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Widens narrow boxes, keeps top and height
 * 2. --dry-run changes nothing
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Console;

use App\Enums\Device;
use App\Models\Capture;
use App\Models\Page;
use App\Models\Section;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SectionsFullWidthCommandTest extends TestCase
{
    use RefreshDatabase;

    private function narrowSection(): Section
    {
        $page = Page::factory()->inReview()->create();
        Capture::factory()->for($page)->create(['device' => Device::Desktop, 'css_width' => 1440]);

        return Section::factory()->for($page)->create([
            'boxes' => ['desktop' => ['x' => 120, 'y' => 900, 'width' => 1200, 'height' => 600]],
        ]);
    }

    // ──────────────────────────────────────────────
    // 1. Widens
    // ──────────────────────────────────────────────
    public function test_it_widens_boxes_to_the_page_width(): void
    {
        // Arrange
        $section = $this->narrowSection();

        // Act
        $this->artisan('sections:full-width')->expectsOutputToContain('Widened 1 section(s).')->assertSuccessful();

        // Assert
        $this->assertSame(['x' => 0, 'y' => 900, 'width' => 1440, 'height' => 600], $section->refresh()->boxes['desktop']);
    }

    // ──────────────────────────────────────────────
    // 2. --dry-run
    // ──────────────────────────────────────────────
    public function test_dry_run_changes_nothing(): void
    {
        $section = $this->narrowSection();

        $this->artisan('sections:full-width --dry-run')->expectsOutputToContain('Would widen 1 section(s).')->assertSuccessful();

        $this->assertSame(120, $section->refresh()->boxes['desktop']['x']);
    }
}
