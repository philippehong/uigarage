<?php

/**
 * PageBrowseTest
 *
 * The page browse list at /pages and /pages/{type} (spec 002, US1): only
 * publicly visible pages, every filter, counts, and the SEO rules.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Listing  - only visible pages, newest first, type route, unknown type
 * 2. Filters  - industry (parent matches child), style (website or
 *               section), color, unknown values ignored, counts
 * 3. SEO      - noindex rules, canonical
 * 4. Multi-select - OR inside a category, AND across, type in the query
 * 5. Fonts    - filter by font, options by source, system fonts only alone (spec 006)
 * ---------------------------------------------------------
 */

namespace Tests\Feature\PublicSite;

use App\Enums\ColorBucketKind;
use App\Models\ColorBucket;
use App\Models\Font;
use App\Models\Industry;
use App\Models\Page;
use App\Models\PageType;
use App\Models\Style;
use App\Models\Website;
use App\Services\Fonts\FontCategorizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesPublicPages;
use Tests\TestCase;

class PageBrowseTest extends TestCase
{
    use CreatesPublicPages;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    // ──────────────────────────────────────────────
    // 1. Listing
    // ──────────────────────────────────────────────
    public function test_only_publicly_visible_pages_are_listed_newest_first(): void
    {
        // Arrange
        $older = $this->publishedPage();
        $older->forceFill(['published_at' => now()->subDay()])->save();
        $newer = $this->publishedPage();
        Page::factory()->inReview()->for(Website::factory()->published())->create();
        Page::factory()->published()->for(Website::factory())->create();

        // Act + Assert
        $this->get('/pages')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('pages/index')
                ->where('pages.total', 2)
                ->where('pages.items.0.id', $newer->id)
                ->where('pages.items.1.id', $older->id)
                ->where('pages.items.0.image.width', 640)
                ->where('pages.items.0.image.height', 480)
                ->where('filters.active.type', []));
    }

    public function test_the_page_type_route_lists_only_that_type(): void
    {
        // Arrange
        $pricing = PageType::factory()->create(['slug' => 'pricing', 'name' => 'Pricing']);
        $match = $this->publishedPage(['page_type_id' => $pricing->id]);
        $this->publishedPage();

        // Act + Assert
        $this->get('/pages/pricing')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('pages.total', 1)
                ->where('pages.items.0.id', $match->id)
                ->where('filters.active.type.0.slug', 'pricing')
                ->where('seo.title', 'Pricing pages from real websites'));
    }

    public function test_an_unknown_page_type_is_a_404(): void
    {
        $this->get('/pages/not-a-type')->assertNotFound();
    }

    // ──────────────────────────────────────────────
    // 2. Filters
    // ──────────────────────────────────────────────
    public function test_a_parent_industry_matches_its_children(): void
    {
        // Arrange
        $finance = Industry::factory()->create(['slug' => 'finance', 'parent_id' => null]);
        $payments = Industry::factory()->create(['slug' => 'finance-payments', 'parent_id' => $finance->id]);
        $match = $this->publishedPage(website: Website::factory()->published()->create(['industry_id' => $payments->id]));
        $this->publishedPage();

        // Act + Assert
        foreach (['finance', 'finance-payments'] as $slug) {
            $this->get("/pages?industry={$slug}")
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('pages.total', 1)
                    ->where('pages.items.0.id', $match->id));
        }
    }

    public function test_style_matches_website_or_visible_section_tags(): void
    {
        // Arrange
        $minimal = Style::factory()->create(['slug' => 'minimal']);
        $byWebsite = $this->publishedPage();
        $byWebsite->website->styles()->attach($minimal);
        $bySection = $this->publishedPage();
        $this->publishedSection($bySection)->styles()->attach($minimal);
        $hiddenOnly = $this->publishedPage();
        $this->publishedSection($hiddenOnly, ['is_hidden' => true])->styles()->attach($minimal);

        // Act + Assert
        $this->get('/pages?style=minimal')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('pages.total', 2)
                ->where('filters.active.style.0.slug', 'minimal'));
    }

    public function test_color_matches_visible_sections(): void
    {
        // Arrange
        $blue = ColorBucket::factory()->create(['kind' => ColorBucketKind::Hue, 'slug' => 'blue']);
        $match = $this->publishedPage();
        $this->publishedSection($match)->colorBuckets()->attach($blue, ['role' => 'dominant']);
        $this->publishedPage();

        // Act + Assert
        $this->get('/pages?color=blue')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('pages.total', 1)
                ->where('pages.items.0.id', $match->id));
    }

    public function test_unknown_filter_values_are_ignored_but_noindex(): void
    {
        $this->publishedPage();

        $this->get('/pages?industry=nope')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('pages.total', 1)
                ->where('filters.active.industry', [])
                ->where('seo.noindex', true));
    }

    public function test_options_count_pages_and_hide_zero_values(): void
    {
        // Arrange - one page has the style on its website and a section,
        // so it still counts once
        $minimal = Style::factory()->create(['slug' => 'minimal', 'name' => 'Minimal']);
        Style::factory()->create(['slug' => 'unused']);
        $page = $this->publishedPage();
        $page->website->styles()->attach($minimal);
        $this->publishedSection($page)->styles()->attach($minimal);

        // Act + Assert
        $this->get('/pages')
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->has('filters.options.styles', 1)
                ->where('filters.options.styles.0.slug', 'minimal')
                ->where('filters.options.styles.0.count', 1));
    }

    // ──────────────────────────────────────────────
    // 3. SEO
    // ──────────────────────────────────────────────
    public function test_thin_lists_are_noindex_and_full_ones_indexable(): void
    {
        // Arrange
        config(['uigarage.public.index_threshold' => 2]);
        $this->publishedPage();

        // Act + Assert - one page is thin
        $this->get('/pages')->assertInertia(fn (Assert $page) => $page
            ->where('seo.noindex', true)
            ->where('seo.canonical', route('pages.index')));

        $this->publishedPage();
        $this->get('/pages')->assertInertia(fn (Assert $page) => $page->where('seo.noindex', false));
    }

    // ──────────────────────────────────────────────
    // 4. Multi-select
    // ──────────────────────────────────────────────
    // Spec 004: several values per category. Blue or Green, never both
    // required; and still AND with the other categories.
    public function test_several_values_in_one_category_widen_the_list(): void
    {
        // Arrange
        $blue = ColorBucket::factory()->create(['kind' => ColorBucketKind::Hue, 'slug' => 'blue', 'name' => 'Blue']);
        $green = ColorBucket::factory()->create(['kind' => ColorBucketKind::Hue, 'slug' => 'green', 'name' => 'Green']);
        $bluePage = $this->publishedPage();
        $this->publishedSection($bluePage)->colorBuckets()->attach($blue, ['role' => 'dominant']);
        $greenPage = $this->publishedPage();
        $this->publishedSection($greenPage)->colorBuckets()->attach($green, ['role' => 'dominant']);
        $this->publishedPage();

        // Act + Assert - comma list and array form both work
        foreach (['/pages?color=blue,green', '/pages?color[]=blue&color[]=green'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('pages.total', 2)
                    ->has('filters.active.color', 2)
                    ->where('seo.noindex', true));
        }
    }

    public function test_categories_still_narrow_each_other(): void
    {
        // Arrange - only one page is both minimal and blue
        $blue = ColorBucket::factory()->create(['kind' => ColorBucketKind::Hue, 'slug' => 'blue']);
        $minimal = Style::factory()->create(['slug' => 'minimal']);
        $both = $this->publishedPage();
        $both->website->styles()->attach($minimal);
        $this->publishedSection($both)->colorBuckets()->attach($blue, ['role' => 'dominant']);
        $this->publishedPage()->website->styles()->attach($minimal);

        // Act + Assert
        $this->get('/pages?style=minimal&color=blue')
            ->assertInertia(fn (Assert $page) => $page
                ->where('pages.total', 1)
                ->where('pages.items.0.id', $both->id));
    }

    public function test_several_page_types_go_in_the_query(): void
    {
        // Arrange
        $pricing = PageType::factory()->create(['slug' => 'pricing']);
        $about = PageType::factory()->create(['slug' => 'about']);
        $this->publishedPage(['page_type_id' => $pricing->id]);
        $this->publishedPage(['page_type_id' => $about->id]);
        $this->publishedPage();

        // Act + Assert - the path type and a query type add up
        $this->get('/pages?type=pricing,about')
            ->assertInertia(fn (Assert $page) => $page->where('pages.total', 2));
        $this->get('/pages/pricing?type=about')
            ->assertInertia(fn (Assert $page) => $page
                ->where('pages.total', 2)
                ->has('filters.active.type', 2));
    }

    // ──────────────────────────────────────────────
    // 5. Fonts
    // ──────────────────────────────────────────────
    private function useFont(Page $page, Font $font): void
    {
        $page->fonts()->attach($font, ['role' => 'body', 'weights' => '[400]', 'uses' => 10]);
    }

    public function test_the_font_filter_lists_pages_set_in_that_font(): void
    {
        // Arrange
        $inter = Font::findOrMake('Inter', 'google');
        $match = $this->publishedPage();
        $this->useFont($match, $inter);
        $this->publishedPage();

        // Act + Assert
        $this->get('/pages?font=inter')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('pages.total', 1)
                ->where('pages.items.0.id', $match->id)
                ->where('filters.active.font.0.name', 'Inter'));
    }

    public function test_font_options_group_by_category_and_hide_system_fonts_beside_real_ones(): void
    {
        // Arrange - Arial next to Inter is noise; Arial alone is the design.
        // Categories come from the rules (spec 012): Google tags, the name.
        $inter = Font::findOrMake('Inter', 'google');
        $lora = Font::findOrMake('Lora', 'google');
        $arial = Font::findOrMake('Arial');
        foreach ([$inter, $lora, $arial] as $font) {
            app(FontCategorizer::class)->categorize($font);
        }
        $mixed = $this->publishedPage();
        $this->useFont($mixed, $inter);
        $this->useFont($mixed, $arial);
        $serif = $this->publishedPage();
        $this->useFont($serif, $lora);
        $systemOnly = $this->publishedPage();
        $this->useFont($systemOnly, $arial);

        // Act + Assert - Sans serif before Serif, A to Z inside
        $this->get('/pages')->assertInertia(fn (Assert $page) => $page
            ->has('filters.options.fonts', 3)
            ->where('filters.options.fonts.0.name', 'Arial')
            ->where('filters.options.fonts.0.group', 'Sans serif')
            ->where('filters.options.fonts.0.count', 1)
            ->where('filters.options.fonts.1.name', 'Inter')
            ->where('filters.options.fonts.1.group', 'Sans serif')
            ->where('filters.options.fonts.2.name', 'Lora')
            ->where('filters.options.fonts.2.group', 'Serif'));
    }
}
