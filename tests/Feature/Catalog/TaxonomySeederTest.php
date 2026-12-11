<?php

/**
 * TaxonomySeederTest
 *
 * Proves the PRD section 5 lists load correctly and that the seeder is safe
 * to run again on a live database.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. test_it_loads_every_list
 * 2. test_types_and_industries_keep_their_parents
 * 3. test_running_twice_adds_nothing_and_keeps_renames
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Catalog;

use App\Enums\ColorBucketKind;
use App\Models\ColorBucket;
use App\Models\Industry;
use App\Models\Keyword;
use App\Models\PageType;
use App\Models\SectionType;
use App\Models\Style;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaxonomySeederTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Every list
    // ──────────────────────────────────────────────
    public function test_it_loads_every_list(): void
    {
        // Act
        $this->seed(TaxonomySeeder::class);

        // Assert - counts match PRD section 5 (styles grown to 42 in spec 004)
        $this->assertSame(60, SectionType::count());
        $this->assertSame(29, PageType::count());
        $this->assertSame(16, Industry::whereNull('parent_id')->count());
        $this->assertSame(76, Industry::whereNotNull('parent_id')->count());
        $this->assertSame(42, Style::count());
        $this->assertTrue(Style::where('name', 'Modern')->exists());
        $this->assertTrue(Style::where('name', 'Tech')->exists());
        $this->assertSame(12, ColorBucket::where('kind', ColorBucketKind::Hue)->count());
        $this->assertSame(7, ColorBucket::where('kind', ColorBucketKind::Tone)->count());
        $this->assertSame(28, Keyword::count());
    }

    // ──────────────────────────────────────────────
    // 2. Parents
    // ──────────────────────────────────────────────
    public function test_types_and_industries_keep_their_parents(): void
    {
        // Act
        $this->seed(TaxonomySeeder::class);

        // Assert
        $this->assertSame('pricing', SectionType::where('slug', 'pricing-table')->firstOrFail()->group->slug);
        $this->assertSame('fintech-and-finance', Industry::where('slug', 'payments')->firstOrFail()->parent?->slug);
        $this->assertSame('sw-blue', ColorBucket::where('slug', 'blue')->firstOrFail()->swatch);
    }

    // ──────────────────────────────────────────────
    // 3. Safe to rerun
    // ──────────────────────────────────────────────
    public function test_running_twice_adds_nothing_and_keeps_renames(): void
    {
        // Arrange - seed once, then an editor renames a value
        $this->seed(TaxonomySeeder::class);
        SectionType::where('slug', 'hero')->update(['name' => 'Hero banner']);
        $before = SectionType::count();

        // Act
        $this->seed(TaxonomySeeder::class);

        // Assert
        $this->assertSame($before, SectionType::count());
        $this->assertSame('Hero banner', SectionType::where('slug', 'hero')->firstOrFail()->name);
    }
}
