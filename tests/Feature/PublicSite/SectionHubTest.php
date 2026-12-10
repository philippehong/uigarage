<?php

/**
 * SectionHubTest
 *
 * The public hub only lists published, visible sections, filters work,
 * the SEO rules hold, and no clean master path ever reaches the props.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Helpers      - publishedSection()
 * 2. Listing      - brand font origin, only published visible, type scope, unknown type 404
 * 3. Filters      - industry (parent matches child), style, color, device
 * 4. Pagination   - 24 per page, links keep filters
 * 5. SEO          - noindex rules, canonical
 * 6. Privacy      - no master path in props
 * ---------------------------------------------------------
 */

namespace Tests\Feature\PublicSite;

use App\Enums\ColorBucketKind;
use App\Models\Capture;
use App\Models\ColorBucket;
use App\Models\Industry;
use App\Models\Page;
use App\Models\Section;
use App\Models\SectionType;
use App\Models\Style;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SectionHubTest extends TestCase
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
    private function publishedSection(array $attributes = [], ?Website $website = null): Section
    {
        $website ??= Website::factory()->published()->create();
        $page = Page::factory()->published()->for($website)->create();

        return Section::factory()->published()->for($page)->create($attributes);
    }

    // ──────────────────────────────────────────────
    // 2. Listing
    // ──────────────────────────────────────────────
    public function test_brand_font_loads_from_the_app_origin(): void
    {
        // The @font-face file must come from public/, never from the Vite
        // dev server, or the font 404s in development.
        $this->get('/sections')
            ->assertOk()
            ->assertSee('href="'.asset('fonts/general-sans.css').'"', false);
    }

    public function test_only_published_visible_sections_are_listed(): void
    {
        // Arrange
        $visible = $this->publishedSection();
        $this->publishedSection(['is_hidden' => true]);
        Section::factory()->for(Page::factory()->inReview())->create();

        // Act + Assert
        $this->get('/sections')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('sections/index')
                ->where('sections.total', 1)
                ->where('sections.items.0.id', $visible->id)
                ->where('type', null));
    }

    public function test_a_type_hub_lists_only_that_type(): void
    {
        // Arrange
        $pricing = SectionType::factory()->create(['slug' => 'pricing-table', 'name' => 'Pricing table']);
        $match = $this->publishedSection(['section_type_id' => $pricing->id]);
        $this->publishedSection();

        // Act + Assert
        $this->get('/sections/pricing-table')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('type.slug', 'pricing-table')
                ->where('sections.total', 1)
                ->where('sections.items.0.id', $match->id)
                ->where('seo.title', 'Pricing table sections from real websites'));
    }

    public function test_an_unknown_type_is_a_404(): void
    {
        $this->get('/sections/not-a-type')->assertNotFound();
    }

    // ──────────────────────────────────────────────
    // 3. Filters
    // ──────────────────────────────────────────────
    public function test_a_parent_industry_matches_its_children(): void
    {
        // Arrange
        $finance = Industry::factory()->create(['slug' => 'finance', 'parent_id' => null]);
        $payments = Industry::factory()->create(['slug' => 'finance-payments', 'parent_id' => $finance->id]);
        $match = $this->publishedSection(website: Website::factory()->published()->create(['industry_id' => $payments->id]));
        $this->publishedSection();

        // Act + Assert
        foreach (['finance', 'finance-payments'] as $slug) {
            $this->get("/sections?industry={$slug}")
                ->assertInertia(fn (Assert $page) => $page
                    ->where('sections.total', 1)
                    ->where('sections.items.0.id', $match->id));
        }
    }

    public function test_style_color_and_device_filters(): void
    {
        // Arrange
        $minimal = Style::factory()->create(['slug' => 'minimal']);
        $blue = ColorBucket::factory()->create(['slug' => 'blue', 'kind' => ColorBucketKind::Hue]);
        $styled = $this->publishedSection();
        $styled->styles()->attach($minimal);
        $colored = $this->publishedSection();
        $colored->colorBuckets()->attach($blue, ['role' => 'accent']);
        $mobile = $this->publishedSection();
        $mobile->forceFill(['images' => [...$mobile->images, 'mobile' => ['thumb' => 'm.webp', 'large' => 'ml.webp']]])->save();

        // Act + Assert
        $this->get('/sections?style=minimal')->assertInertia(fn (Assert $page) => $page->where('sections.total', 1)->where('sections.items.0.id', $styled->id)->where('filters.active.style.slug', 'minimal'));
        $this->get('/sections?color=blue')->assertInertia(fn (Assert $page) => $page->where('sections.total', 1)->where('sections.items.0.id', $colored->id));
        $this->get('/sections?device=mobile')->assertInertia(fn (Assert $page) => $page->where('sections.total', 1)->where('sections.items.0.id', $mobile->id));
    }

    public function test_options_hide_values_with_no_results(): void
    {
        // Arrange
        $used = Style::factory()->create(['slug' => 'used']);
        Style::factory()->create(['slug' => 'unused']);
        $this->publishedSection()->styles()->attach($used);

        // Act + Assert
        $this->get('/sections')->assertInertia(fn (Assert $page) => $page
            ->has('filters.options.styles', 1)
            ->where('filters.options.styles.0.slug', 'used')
            ->where('filters.options.styles.0.count', 1));
    }

    public function test_an_unknown_filter_value_is_ignored_but_noindex(): void
    {
        $this->publishedSection();

        $this->get('/sections?style=nope')->assertInertia(fn (Assert $page) => $page
            ->where('sections.total', 1)
            ->where('filters.active.style', null)
            ->where('seo.noindex', true));
    }

    // ──────────────────────────────────────────────
    // 4. Pagination
    // ──────────────────────────────────────────────
    public function test_pages_hold_24_and_links_keep_filters(): void
    {
        // Arrange
        $website = Website::factory()->published()->create();
        $page = Page::factory()->published()->for($website)->create();
        Section::factory()->count(30)->published()->for($page)->create();

        // Act + Assert
        $this->get('/sections?device=desktop')->assertInertia(fn (Assert $inertia) => $inertia
            ->has('sections.items', 24)
            ->where('sections.lastPage', 2)
            ->where('sections.nextUrl', fn (string $url) => str_contains($url, 'device=desktop') && str_contains($url, 'page=2')));
    }

    // ──────────────────────────────────────────────
    // 5. SEO
    // ──────────────────────────────────────────────
    public function test_thin_hubs_are_noindex_and_full_ones_are_indexed(): void
    {
        // Arrange - 11 results: under the threshold of 12
        $website = Website::factory()->published()->create();
        $page = Page::factory()->published()->for($website)->create();
        Section::factory()->count(11)->published()->for($page)->create();

        // Act + Assert
        $this->get('/sections')->assertInertia(fn (Assert $inertia) => $inertia->where('seo.noindex', true));

        Section::factory()->published()->for($page)->create();
        $this->get('/sections')->assertInertia(fn (Assert $inertia) => $inertia
            ->where('seo.noindex', false)
            ->where('seo.canonical', route('sections.index')));
    }

    // ──────────────────────────────────────────────
    // 6. Privacy
    // ──────────────────────────────────────────────
    public function test_no_master_path_reaches_the_page(): void
    {
        // Arrange
        $section = $this->publishedSection();
        Capture::factory()->for($section->page)->create(['master_path' => 'secret/master-path.png']);

        // Act
        $response = $this->get('/sections');

        // Assert
        $response->assertDontSee('master-path', false);
        $response->assertDontSee('masters', false);
    }
}
