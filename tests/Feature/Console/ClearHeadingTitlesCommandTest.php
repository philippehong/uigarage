<?php

/**
 * ClearHeadingTitlesCommandTest
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Clears titles copied from the heading, keeps editor titles
 * 2. --dry-run changes nothing
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Console;

use App\Models\Section;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClearHeadingTitlesCommandTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Clears heading copies only
    // ──────────────────────────────────────────────
    public function test_it_clears_heading_titles_and_keeps_editor_titles(): void
    {
        // Arrange
        $copied = Section::factory()->create([
            'title' => 'GitHub Platform',
            'structured_data' => ['copy' => ['headings' => ["GitHub   Platform\n", 'Other']]],
        ]);
        $edited = Section::factory()->create([
            'title' => 'Product walkthrough',
            'structured_data' => ['copy' => ['headings' => ['GitHub Platform']]],
        ]);

        // Act
        $this->artisan('sections:clear-heading-titles')->assertSuccessful();

        // Assert
        $this->assertNull($copied->refresh()->title);
        $this->assertSame('Product walkthrough', $edited->refresh()->title);
    }

    // ──────────────────────────────────────────────
    // 2. --dry-run
    // ──────────────────────────────────────────────
    public function test_dry_run_changes_nothing(): void
    {
        $section = Section::factory()->create([
            'title' => 'Hello',
            'structured_data' => ['copy' => ['headings' => ['Hello']]],
        ]);

        $this->artisan('sections:clear-heading-titles --dry-run')
            ->expectsOutputToContain('Would clear 1 heading titles.')
            ->assertSuccessful();

        $this->assertSame('Hello', $section->refresh()->title);
    }
}
