<?php

/**
 * MoreIndustriesTest
 *
 * The 2026-12-11 industry update: the migration that brings a seeded
 * database to the new list, and the admin dropdown search that finds a
 * whole group by its parent name ("SaaS").
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Migration - adds the new values, renames No-code, sets 3 websites
 * 2. Migration - does nothing on an empty (fresh) database
 * 3. Search    - a parent name lists all its children
 * 4. Search    - a child name lists only matching children
 * ---------------------------------------------------------
 *
 * @see database/migrations/2026_12_11_300000_add_more_industries.php
 * @see App\Filament\Support\TaxonomyOptions::searchIndustries()
 */

namespace Tests\Feature\Catalog;

use App\Filament\Support\TaxonomyOptions;
use App\Models\Industry;
use App\Models\Website;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MoreIndustriesTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_SLUGS = [
        'project-management', 'cloud-and-hosting', 'databases-and-backend', 'monitoring-and-observability',
        'website-builders', 'email-and-newsletters', 'forms-and-scheduling', 'ai-coding', 'ai-models-and-labs',
        'ai-search', 'e-commerce-platforms',
    ];

    // ──────────────────────────────────────────────
    // 1. Migration on a database seeded with the old list
    // ──────────────────────────────────────────────
    public function test_migration_adds_new_industries_and_sets_the_three_websites(): void
    {
        // Arrange: rebuild the old list (no new values, "No-code" as before)
        // and the three websites without industries.
        $this->seed(TaxonomySeeder::class);
        Industry::whereIn('slug', self::NEW_SLUGS)->delete();
        Industry::where('slug', 'no-code-and-automation')->update(['name' => 'No-code', 'slug' => 'no-code']);
        $noCodeId = Industry::where('slug', 'no-code')->value('id');
        foreach (['stripe.com', 'github.com', 'linear.app'] as $domain) {
            Website::factory()->create(['domain' => $domain, 'industry_id' => null, 'secondary_industry_id' => null]);
        }

        // Act
        $this->migration()->up();

        // Assert: every new value sits under the right parent, the rename
        // kept the same row, and the three websites are tagged.
        foreach (self::NEW_SLUGS as $slug) {
            $this->assertTrue(Industry::where('slug', $slug)->exists(), "Missing {$slug}");
        }
        $this->assertSame('saas-and-software', Industry::where('slug', 'project-management')->firstOrFail()->parent?->slug);
        $this->assertSame('ai', Industry::where('slug', 'ai-coding')->firstOrFail()->parent?->slug);
        $this->assertSame('No-code and automation', Industry::findOrFail($noCodeId)->name);
        $this->assertSame('no-code-and-automation', Industry::findOrFail($noCodeId)->slug);

        $this->assertWebsiteIndustries('stripe.com', 'payments', 'developer-tools');
        $this->assertWebsiteIndustries('github.com', 'developer-tools', null);
        $this->assertWebsiteIndustries('linear.app', 'project-management', 'developer-tools');

        // Running the seeder afterwards adds nothing: same names, same slugs.
        $before = Industry::count();
        $this->seed(TaxonomySeeder::class);
        $this->assertSame($before, Industry::count());
    }

    // ──────────────────────────────────────────────
    // 2. Migration on a fresh database
    // ──────────────────────────────────────────────
    public function test_migration_does_nothing_before_the_list_is_seeded(): void
    {
        // Act: RefreshDatabase already ran it once on empty tables.
        $this->migration()->up();

        // Assert
        $this->assertSame(0, Industry::count());
    }

    // ──────────────────────────────────────────────
    // 3. Search by parent name
    // ──────────────────────────────────────────────
    public function test_search_by_parent_name_lists_the_whole_group(): void
    {
        // Arrange
        $this->seed(TaxonomySeeder::class);

        // Act
        $results = TaxonomyOptions::searchIndustries('saas');

        // Assert: only the SaaS group, with all 19 of its values.
        $this->assertSame(['SaaS and software'], array_keys($results));
        $this->assertCount(19, $results['SaaS and software']);
        $this->assertContains('Developer tools', $results['SaaS and software']);
    }

    // ──────────────────────────────────────────────
    // 4. Search by child name
    // ──────────────────────────────────────────────
    public function test_search_by_child_name_lists_only_matching_children(): void
    {
        // Arrange
        $this->seed(TaxonomySeeder::class);

        // Act
        $results = TaxonomyOptions::searchIndustries('Payments');

        // Assert
        $this->assertSame(['Fintech and finance' => [Industry::where('slug', 'payments')->value('id') => 'Payments']], $results);
    }

    // ──────────────────────────────────────────────
    // Helpers
    // ──────────────────────────────────────────────
    private function migration(): Migration
    {
        /** @var Migration $migration */
        $migration = require database_path('migrations/2026_12_11_300000_add_more_industries.php');

        return $migration;
    }

    private function assertWebsiteIndustries(string $domain, string $mainSlug, ?string $secondSlug): void
    {
        $website = Website::with(['industry', 'secondaryIndustry'])->where('domain', $domain)->firstOrFail();

        $this->assertSame($mainSlug, $website->industry?->slug, "{$domain} main industry");
        $this->assertSame($secondSlug, $website->secondaryIndustry?->slug, "{$domain} second industry");
    }
}
