<?php

/**
 * MorePageAndSectionTypesTest
 *
 * The 2026-12-11 list update: 14 page types and 15 section types. The
 * migration brings a seeded database up to the new lists, puts each type
 * in the right group, and adds nothing twice.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Seeded database - new types added at the end, in the right group
 * 2. Fresh database  - nothing happens, the seeder adds them later
 * ---------------------------------------------------------
 *
 * @see database/migrations/2026_12_12_200000_add_more_page_and_section_types.php
 */

namespace Tests\Feature\Catalog;

use App\Models\PageType;
use App\Models\SectionType;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MorePageAndSectionTypesTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_PAGE_SLUGS = [
        'leaderboard-and-rankings', 'resources-hub', 'directory-and-showcase', 'solutions', 'enterprise',
        'security-and-trust-center', 'partners', 'community-and-forum', 'help-center', 'press-and-newsroom',
        'book-a-demo', 'free-tool', 'roadmap', 'status-page',
    ];

    private const NEW_SECTION_SLUGS = [
        'leaderboard-and-ranked-list' => 'content', 'resource-cards' => 'content', 'category-and-topic-grid' => 'content',
        'filter-and-sort-bar' => 'content', 'table-of-contents' => 'content', 'related-articles' => 'content',
        'author-bio' => 'content', 'events-list' => 'content', 'code-snippet-and-api-example' => 'product',
        'interactive-demo-and-product-tour' => 'product', 'tabbed-features' => 'product',
        'security-and-compliance-badges' => 'social-proof', 'job-listings' => 'company',
        'app-download-badges' => 'conversion', 'sticky-cta-bar' => 'conversion',
    ];

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_12_200000_add_more_page_and_section_types.php');
    }

    // ──────────────────────────────────────────────
    // 1. Seeded database
    // ──────────────────────────────────────────────
    public function test_migration_adds_the_new_types_to_a_seeded_database(): void
    {
        // Arrange - the old lists, without the new values
        $this->seed(TaxonomySeeder::class);
        PageType::whereIn('slug', self::NEW_PAGE_SLUGS)->delete();
        SectionType::whereIn('slug', array_keys(self::NEW_SECTION_SLUGS))->delete();
        $lastPosition = (int) PageType::max('position');

        // Act
        $this->migration()->up();

        // Assert - every value is back, page types after the old ones,
        // section types in their group
        foreach (self::NEW_PAGE_SLUGS as $slug) {
            $this->assertGreaterThan($lastPosition, PageType::where('slug', $slug)->value('position'), "Missing or misplaced {$slug}");
        }
        foreach (self::NEW_SECTION_SLUGS as $slug => $groupSlug) {
            $this->assertSame($groupSlug, SectionType::where('slug', $slug)->first()?->group?->slug, "Wrong group for {$slug}");
        }

        // Running both again adds nothing
        $pages = PageType::count();
        $sections = SectionType::count();
        $this->migration()->up();
        $this->seed(TaxonomySeeder::class);
        $this->assertSame([$pages, $sections], [PageType::count(), SectionType::count()]);
    }

    // ──────────────────────────────────────────────
    // 2. Fresh database
    // ──────────────────────────────────────────────
    public function test_migration_does_nothing_on_an_empty_database(): void
    {
        // Act
        $this->migration()->up();

        // Assert
        $this->assertSame(0, PageType::count());
        $this->assertSame(0, SectionType::count());
    }
}
