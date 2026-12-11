<?php

/**
 * PagesCleanTitlesCommandTest
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Renames old pages and keeps the site title
 * 2. --dry-run changes nothing
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Console;

use App\Models\Page;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PagesCleanTitlesCommandTest extends TestCase
{
    use RefreshDatabase;

    private function oldPage(): Page
    {
        $website = Website::factory()->create(['name' => 'GitHub']);

        return Page::factory()->for($website)->create([
            'path' => '/features',
            'title' => 'GitHub Features · GitHub',
            'original_title' => null,
        ]);
    }

    // ──────────────────────────────────────────────
    // 1. Renames
    // ──────────────────────────────────────────────
    public function test_it_renames_pages_and_keeps_the_site_title(): void
    {
        // Arrange
        $page = $this->oldPage();

        // Act
        $this->artisan('pages:clean-titles')->expectsOutputToContain('Renamed 1 page(s).')->assertSuccessful();

        // Assert - and a second run finds nothing left
        $page->refresh();
        $this->assertSame('GitHub Features', $page->title);
        $this->assertSame('GitHub Features · GitHub', $page->original_title);
        $this->artisan('pages:clean-titles')->expectsOutputToContain('Renamed 0 page(s).');
    }

    // ──────────────────────────────────────────────
    // 2. --dry-run
    // ──────────────────────────────────────────────
    public function test_dry_run_changes_nothing(): void
    {
        $page = $this->oldPage();

        $this->artisan('pages:clean-titles --dry-run')->expectsOutputToContain('Would rename 1 page(s).')->assertSuccessful();

        $this->assertSame('GitHub Features · GitHub', $page->refresh()->title);
    }
}
