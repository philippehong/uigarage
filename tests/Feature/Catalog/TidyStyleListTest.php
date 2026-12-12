<?php

/**
 * TidyStyleListTest
 *
 * Philippe's style review (2026-12-12): colour words leave the list, near
 * duplicates merge into one style, seven trends are added, and every
 * style gets a group that the public Style filter shows as headings.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Migration    - tags move to the merged style, colour words go, groups set
 * 2. Seeder       - a fresh install gets the grouped list
 * 3. Style filter - options arrive grouped, in group order
 * 4. Old URLs     - merged styles redirect
 * ---------------------------------------------------------
 *
 * @see database/migrations/2026_12_12_500000_tidy_style_list.php
 */

namespace Tests\Feature\Catalog;

use App\Models\Section;
use App\Models\Style;
use App\Models\Website;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TidyStyleListTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_12_500000_tidy_style_list.php');
    }

    private function idOf(string $slug): int
    {
        return (int) Style::where('slug', $slug)->value('id');
    }

    // ──────────────────────────────────────────────
    // 1. Migration
    // ──────────────────────────────────────────────
    public function test_migration_merges_removes_adds_and_groups_styles(): void
    {
        // Arrange - the old list (down() puts it back), with a site tagged
        // Clean + Minimal + Dark mode and a section tagged Vintage
        $this->seed(TaxonomySeeder::class);
        $this->migration()->down();
        $website = Website::factory()->create();
        $website->styles()->sync([$this->idOf('clean'), $this->idOf('minimal'), $this->idOf('dark-mode')]);
        $section = Section::factory()->create();
        $section->styles()->sync([$this->idOf('vintage')]);

        // Act
        $this->migration()->up();

        // Assert - Clean folded into Minimal (once), Dark mode gone,
        // Vintage became Retro
        $this->assertSame(['minimal'], $website->fresh()->styles->pluck('slug')->all());
        $this->assertSame(['retro'], $section->fresh()->styles->pluck('slug')->all());
        foreach (['clean', 'vintage', 'startup', 'modern', 'dark-mode', 'monochrome', 'pastel', 'colorful', 'gradient'] as $slug) {
            $this->assertFalse(Style::where('slug', $slug)->exists(), "{$slug} should be gone");
        }

        // The new trends exist and every style has a known group
        foreach (['neo-brutalism', 'claymorphism', 'skeuomorphic', 'maximalist', 'pixel', 'neon', 'motion-led'] as $slug) {
            $this->assertTrue(Style::where('slug', $slug)->exists(), "{$slug} missing");
        }
        $this->assertSame(0, Style::whereNull('group')->count());
        $this->assertSame('technique', Style::where('slug', 'glassmorphism')->value('group'));

        // Running the seeder afterwards adds nothing
        $count = Style::count();
        $this->seed(TaxonomySeeder::class);
        $this->assertSame($count, Style::count());
    }

    public function test_an_editor_style_keeps_working_and_goes_after_the_list(): void
    {
        // Arrange - a style an editor added in the admin
        $this->seed(TaxonomySeeder::class);
        $this->migration()->down();
        Style::create(['name' => 'Kawaii', 'slug' => 'kawaii', 'position' => 0]);

        // Act
        $this->migration()->up();

        // Assert - kept, no group, placed after the seeded list
        $kawaii = Style::where('slug', 'kawaii')->firstOrFail();
        $this->assertNull($kawaii->group);
        $this->assertSame('Other', $kawaii->groupLabel());
        $this->assertGreaterThan((int) Style::whereNotNull('group')->max('position'), $kawaii->position);
    }

    // ──────────────────────────────────────────────
    // 2. Seeder
    // ──────────────────────────────────────────────
    public function test_seeder_gives_every_style_a_group(): void
    {
        $this->seed(TaxonomySeeder::class);

        $this->assertSame(41, Style::count());
        $this->assertSame(0, Style::whereNull('group')->count());
        $this->assertSame(array_keys(Style::GROUPS), array_keys(TaxonomySeeder::STYLES));
    }

    // ──────────────────────────────────────────────
    // 3. Style filter order
    // ──────────────────────────────────────────────
    public function test_styles_sort_by_group_then_name(): void
    {
        $this->seed(TaxonomySeeder::class);

        $sorted = Style::inFilterOrder(Style::whereIn('slug', ['spacious', 'retro', 'bold', 'pixel', 'minimal'])->get());

        $this->assertSame(['Bold', 'Minimal', 'Retro', 'Pixel', 'Spacious'], $sorted->pluck('name')->all());
        $this->assertSame(['Mood', 'Mood', 'Era and movement', 'Technique', 'Layout'], $sorted->map->groupLabel()->all());
    }

    // ──────────────────────────────────────────────
    // 4. Old URLs
    // ──────────────────────────────────────────────
    public function test_old_style_urls_redirect(): void
    {
        $this->get('/styles/clean')->assertRedirect('/styles/minimal')->assertStatus(301);
        $this->get('/styles/dark-mode')->assertRedirect('/pages')->assertStatus(301);
    }
}
