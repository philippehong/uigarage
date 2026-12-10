<?php

/**
 * SlugAllocatorTest
 *
 * Slugs are public URLs, so clashes get a number and never overwrite.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. test_website_slugs_get_a_number_on_clash
 * 2. test_page_slugs_come_from_the_path
 * 3. test_section_slugs_repeat_with_numbers
 * 4. test_website_queue_from_domain_sets_name_slug_and_status
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Catalog;

use App\Enums\WebsiteStatus;
use App\Models\Page;
use App\Models\Website;
use App\Support\SlugAllocator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SlugAllocatorTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Websites
    // ──────────────────────────────────────────────
    public function test_website_slugs_get_a_number_on_clash(): void
    {
        // Arrange
        Website::factory()->create(['slug' => 'linear']);

        // Act + Assert
        $this->assertSame('linear-2', SlugAllocator::forWebsite('Linear'));
    }

    // ──────────────────────────────────────────────
    // 2. Pages
    // ──────────────────────────────────────────────
    public function test_page_slugs_come_from_the_path(): void
    {
        // Arrange
        $website = Website::factory()->create();
        Page::factory()->for($website)->create(['slug' => 'pricing']);

        // Act + Assert
        $this->assertSame('home', SlugAllocator::forPagePath($website->id, '/'));
        $this->assertSame('pricing-teams', SlugAllocator::forPagePath($website->id, '/pricing/teams/'));
        $this->assertSame('pricing-2', SlugAllocator::forPagePath($website->id, '/pricing'));
    }

    // ──────────────────────────────────────────────
    // 3. Sections
    // ──────────────────────────────────────────────
    public function test_section_slugs_repeat_with_numbers(): void
    {
        $this->assertSame(
            ['navbar', 'features-grid', 'features-grid-2', 'footer'],
            SlugAllocator::sequence(['navbar', 'features-grid', 'features-grid', 'footer']),
        );
    }

    // ──────────────────────────────────────────────
    // 4. Website::queueFromDomain()
    // ──────────────────────────────────────────────
    public function test_website_queue_from_domain_sets_name_slug_and_status(): void
    {
        // Act
        $website = Website::queueFromDomain('https://www.Linear.app/');

        // Assert
        $this->assertSame('linear.app', $website->domain);
        $this->assertSame('Linear', $website->name);
        $this->assertSame('linear', $website->slug);
        $this->assertSame(WebsiteStatus::Queued, $website->fresh()?->status);
    }
}
