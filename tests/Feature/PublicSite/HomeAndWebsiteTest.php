<?php

/**
 * HomeAndWebsiteTest
 *
 * The home page and the website page (spec 002, FR-001 and US1b), the
 * public navigation, and the removed section URLs (US4).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Home          - newest cards, no in-review page, brand font origin
 * 2. Website page  - only published pages, 404 for unpublished or empty
 * 3. Removed URLs  - section hub and section pages are 404, no links to them
 * ---------------------------------------------------------
 */

namespace Tests\Feature\PublicSite;

use App\Models\Page;
use App\Models\SectionType;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesPublicPages;
use Tests\TestCase;

class HomeAndWebsiteTest extends TestCase
{
    use CreatesPublicPages;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    // ──────────────────────────────────────────────
    // 1. Home
    // ──────────────────────────────────────────────
    public function test_home_shows_the_newest_published_pages(): void
    {
        // Arrange
        $page = $this->publishedPage();
        Page::factory()->inReview()->for(Website::factory()->published())->create();

        // Act + Assert
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->component('home')
                ->has('pages', 1)
                ->where('pages.0.id', $page->id)
                ->where('total', 1));
    }

    public function test_brand_font_loads_from_the_app_origin(): void
    {
        // The @font-face file must come from public/, never from the Vite
        // dev server, or the font 404s in development.
        $this->get('/')
            ->assertOk()
            ->assertSee('href="'.asset('fonts/general-sans.css').'"', false);
    }

    // ──────────────────────────────────────────────
    // 2. Website page
    // ──────────────────────────────────────────────
    public function test_the_website_page_lists_only_published_pages(): void
    {
        // Arrange
        $website = Website::factory()->published()->create();
        $this->publishedPage(website: $website);
        $this->publishedPage(website: $website);
        Page::factory()->inReview()->for($website)->create();

        // Act + Assert
        $this->get("/sites/{$website->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->component('sites/show')
                ->where('website.name', $website->name)
                ->has('pages', 2));
    }

    public function test_unpublished_or_empty_websites_are_a_404(): void
    {
        $unpublished = Website::factory()->create();
        $empty = Website::factory()->published()->create();
        Page::factory()->inReview()->for($empty)->create();

        $this->get("/sites/{$unpublished->slug}")->assertNotFound();
        $this->get("/sites/{$empty->slug}")->assertNotFound();
        $this->get('/sites/nope')->assertNotFound();
    }

    // ──────────────────────────────────────────────
    // 3. Removed URLs
    // ──────────────────────────────────────────────
    // Philippe's decision (2026-12-10): sections have no URL of their
    // own. The site has not launched, so there are no redirects.
    public function test_section_hub_and_section_pages_are_gone(): void
    {
        // Arrange
        SectionType::factory()->create(['slug' => 'pricing-table']);
        $page = $this->publishedPage();
        $section = $this->publishedSection($page, ['slug' => 'hero']);

        // Act + Assert
        $this->get('/sections')->assertNotFound();
        $this->get('/sections/pricing-table')->assertNotFound();
        $this->get("/sites/{$page->website->slug}/{$page->slug}/{$section->slug}")->assertNotFound();
    }

    public function test_no_public_page_links_to_a_section_url(): void
    {
        $page = $this->publishedPage();
        $this->publishedSection($page);

        foreach (['/', '/pages', "/sites/{$page->website->slug}", "/sites/{$page->website->slug}/{$page->slug}"] as $url) {
            $content = (string) $this->get($url)->assertOk()->getContent();
            // Links appear raw in HTML and with escaped slashes in the
            // Inertia page JSON. Image paths on the storage disk are fine.
            $this->assertStringNotContainsString(url('/sections'), $content, $url);
            $this->assertStringNotContainsString(str_replace('/', '\\/', url('/sections')), $content, $url);
            $this->assertStringNotContainsString('href="/sections', $content, $url);
        }
    }
}
