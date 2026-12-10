<?php

/**
 * SectionPageTest
 *
 * The public section page answers only for a published, visible section
 * of a published page, shows only devices that have images, and never
 * exposes a clean master.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Helpers   - publishedSection(), urlFor()
 * 2. Happy     - props, devices, similar sections, seo
 * 3. 404s      - hidden, unpublished, wrong website, wrong page
 * 4. Privacy   - no master path
 * ---------------------------------------------------------
 */

namespace Tests\Feature\PublicSite;

use App\Models\Capture;
use App\Models\Page;
use App\Models\Section;
use App\Models\SectionType;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SectionPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    // ──────────────────────────────────────────────
    // 1. Helpers
    // ──────────────────────────────────────────────
    /** @param array<string, mixed> $attributes */
    private function publishedSection(array $attributes = []): Section
    {
        $page = Page::factory()->published()->for(Website::factory()->published())->create();

        return Section::factory()->published()->for($page)->create($attributes);
    }

    private function urlFor(Section $section): string
    {
        return "/sites/{$section->page->website->slug}/{$section->page->slug}/{$section->slug}";
    }

    // ──────────────────────────────────────────────
    // 2. Happy path
    // ──────────────────────────────────────────────
    public function test_a_published_section_renders_with_its_images_and_similar_ones(): void
    {
        // Arrange
        $type = SectionType::factory()->create(['name' => 'Pricing table']);
        $section = $this->publishedSection(['section_type_id' => $type->id, 'title' => 'Plans']);
        $similar = $this->publishedSection(['section_type_id' => $type->id]);
        $this->publishedSection();

        // Act + Assert
        $this->get($this->urlFor($section))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('sections/show', shouldExist: false)
                ->where('section.title', 'Plans')
                ->has('section.devices', 1)
                ->where('section.devices.0.device', 'desktop')
                ->where('section.devices.0.width', 1440)
                ->where('section.devices.0.height', 800)
                ->has('similar', 1)
                ->where('similar.0.id', $similar->id)
                ->where('seo.noindex', false)
                ->where('seo.canonical', url($this->urlFor($section)))
                ->where('seo.title', "Plans: Pricing table section from {$section->page->website->name}"));
    }

    // ──────────────────────────────────────────────
    // 3. 404s
    // ──────────────────────────────────────────────
    public function test_hidden_and_unpublished_sections_are_404(): void
    {
        $hidden = $this->publishedSection(['is_hidden' => true]);
        $this->get($this->urlFor($hidden))->assertNotFound();

        $inReview = Section::factory()->for(Page::factory()->inReview())->create();
        $this->get($this->urlFor($inReview))->assertNotFound();
    }

    public function test_a_section_under_the_wrong_website_or_page_is_404(): void
    {
        // Arrange
        $section = $this->publishedSection();
        $other = $this->publishedSection();

        // Act + Assert
        $this->get("/sites/{$other->page->website->slug}/{$section->page->slug}/{$section->slug}")->assertNotFound();
        $this->get("/sites/{$section->page->website->slug}/{$other->page->slug}/{$section->slug}")->assertNotFound();
    }

    // ──────────────────────────────────────────────
    // 4. Privacy
    // ──────────────────────────────────────────────
    public function test_no_master_path_reaches_the_page(): void
    {
        $section = $this->publishedSection();
        Capture::factory()->for($section->page)->create(['master_path' => 'secret/master-path.png']);

        $this->get($this->urlFor($section))
            ->assertOk()
            ->assertDontSee('master-path', false);
    }
}
