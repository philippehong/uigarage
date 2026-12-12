<?php

/**
 * SectionTypePagesTest
 *
 * Spec 011, US7 (rebuilt 2026-12-12 to match Pages and Sites): /sections
 * lists every public section with the shared filters, and /sections/{type}
 * is the same list with one type picked from the path. Cards carry Copy
 * prompt data and link to the section inside its page.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. index()   - every public section, filter props, section-level filters
 * 2. show()    - cards, anchors, copy data, 404, noindex, device switch
 * 2b. preview  - a window onto the page from the section's top
 * 3. Sitemap   - section type pages from 3 sections
 * ---------------------------------------------------------
 */

namespace Tests\Feature\PublicSite;

use App\Enums\ColorBucketKind;
use App\Models\ColorBucket;
use App\Models\Industry;
use App\Models\Page;
use App\Models\SectionType;
use App\Models\SectionTypeGroup;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesPublicPages;
use Tests\TestCase;

class SectionTypePagesTest extends TestCase
{
    use CreatesPublicPages;
    use RefreshDatabase;

    private function type(string $name = 'Pricing table', string $slug = 'pricing-table'): SectionType
    {
        $group = SectionTypeGroup::factory()->create(['name' => 'Commerce']);

        return SectionType::factory()->create(['name' => $name, 'slug' => $slug, 'section_type_group_id' => $group->id]);
    }

    /** Adds $count public sections of $type, each on its own public page. */
    private function examples(SectionType $type, int $count): void
    {
        foreach (range(1, $count) as $i) {
            $this->publishedSection($this->publishedPage(), ['section_type_id' => $type->id]);
        }
    }

    // ──────────────────────────────────────────────
    // 1. index()
    // ──────────────────────────────────────────────
    public function test_the_index_lists_every_public_section_with_the_filter_bar(): void
    {
        $pricing = $this->type();
        $this->examples($pricing, 2);
        $hero = SectionType::factory()->create(['name' => 'Hero', 'slug' => 'hero', 'section_type_group_id' => $pricing->section_type_group_id]);
        $this->examples($hero, 1);
        $this->publishedSection($this->publishedPage(), ['section_type_id' => $hero->id, 'is_hidden' => true]);

        $this->get('/sections')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('sections/index')
                ->where('sections.total', 3)
                ->where('device', null)
                ->where('search', null)
                ->where('filters.active.section', [])
                ->has('filters.options.sections', 2)
                ->where('filters.options.sections.0.slug', 'hero')
                ->where('filters.options.sections.0.count', 1)
                ->where('filters.options.sections.1.count', 2)
                ->where('seo.breadcrumbs.1.label', 'Sections'));
    }

    // A color is a section-level filter: a blue hero is listed, a hero
    // on a page that only has something else blue is not.
    public function test_a_color_filter_applies_to_the_section_itself(): void
    {
        $hero = $this->type('Hero', 'hero');
        $blue = ColorBucket::factory()->create(['kind' => ColorBucketKind::Hue, 'slug' => 'blue', 'name' => 'Blue']);
        $page = $this->publishedPage();
        $blueHero = $this->publishedSection($page, ['section_type_id' => $hero->id]);
        $blueHero->colorBuckets()->attach($blue, ['role' => 'dominant']);
        $other = $this->publishedSection($page);
        $other->colorBuckets()->attach($blue, ['role' => 'dominant']);
        $this->publishedSection($this->publishedPage(), ['section_type_id' => $hero->id]);

        $this->get('/sections/hero?color=blue')
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('sections.total', 1)
                ->where('sections.items.0.id', $blueHero->id)
                ->where('filters.active.color.0.slug', 'blue')
                ->where('seo.noindex', true));
    }

    public function test_page_level_filters_and_the_word_search_narrow_the_list(): void
    {
        $fintech = Industry::factory()->create(['slug' => 'fintech']);
        $match = $this->publishedSection(
            $this->publishedPage(website: Website::factory()->published()->create(['industry_id' => $fintech->id])),
            ['title' => 'Start your free trial today'],
        );
        $this->publishedSection($this->publishedPage(), ['title' => 'Start your free trial today']);
        $this->publishedSection($match->page, ['title' => 'Contact sales']);

        $this->get('/sections?industry=fintech&q=free+trial')
            ->assertInertia(fn (Assert $page) => $page
                ->where('sections.total', 1)
                ->where('sections.items.0.id', $match->id)
                ->where('search', 'free trial'));
    }

    // ──────────────────────────────────────────────
    // 2. show()
    // ──────────────────────────────────────────────
    public function test_a_type_page_lists_cards_that_link_into_their_page(): void
    {
        $pricing = $this->type();
        $page = $this->publishedPage();
        $section = $this->publishedSection($page, ['section_type_id' => $pricing->id, 'title' => 'Plans']);
        $this->examples($pricing, 2);

        $this->get('/sections/pricing-table')
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->component('sections/index')
                ->where('device', null)
                ->where('filters.active.section.0.slug', 'pricing-table')
                ->where('sections.total', 3)
                ->where('seo.title', 'Pricing table examples from real websites')
                ->where('seo.noindex', false)
                ->where('seo.canonical', route('sections.show', ['sectionType' => 'pricing-table']))
                ->where('seo.breadcrumbs.2.label', 'Pricing table')
                ->has('sections.items.2', fn (Assert $card) => $card
                    ->where('id', $section->id)
                    ->where('title', 'Plans')
                    ->where('href', route('sites.page', ['website' => $page->website->slug, 'page' => $page->slug]).'#'.$section->slug)
                    ->where('copy.uigarage', 'section')
                    ->where('copy_image', "/downloads/sections/{$section->id}/desktop/clean")
                    ->etc()));
    }

    public function test_an_empty_type_is_a_404_and_a_thin_one_is_noindex(): void
    {
        $this->type('Empty', 'empty');
        $this->get('/sections/empty')->assertNotFound();

        $thin = $this->type('Thin', 'thin');
        $this->examples($thin, 1);
        $this->get('/sections/thin')->assertInertia(fn (Assert $page) => $page->where('seo.noindex', true));
    }

    public function test_the_mobile_view_shows_mobile_crops_only_and_is_noindex(): void
    {
        $pricing = $this->type();
        $this->examples($pricing, 3);
        $phone = $this->publishedSection($this->publishedPage(), [
            'section_type_id' => $pricing->id,
            'boxes' => ['mobile' => ['x' => 0, 'y' => 0, 'width' => 390, 'height' => 700]],
        ]);

        $this->get('/sections/pricing-table?device=mobile')
            ->assertInertia(fn (Assert $page) => $page
                ->where('device', 'mobile')
                ->where('sections.total', 1)
                ->where('sections.items.0.id', $phone->id)
                ->where('seo.noindex', true));
    }

    public function test_sections_on_pages_that_are_not_public_are_left_out(): void
    {
        $pricing = $this->type();
        $draft = Page::factory()->create();
        $this->publishedSection($draft, ['section_type_id' => $pricing->id]);

        $this->get('/sections/pricing-table')->assertNotFound();
    }

    // ──────────────────────────────────────────────
    // 2b. preview
    // ──────────────────────────────────────────────
    // The fake page is 1440 x 4000 in two tiles (0-3000, 3000-4000), so a
    // desktop window is 900 high (16:10).
    public function test_the_card_preview_is_a_window_onto_the_page_from_the_section_top(): void
    {
        $nav = $this->type('Navbar', 'navbar');
        $page = $this->publishedPage();
        $this->publishedSection($page, [
            'section_type_id' => $nav->id,
            'boxes' => ['desktop' => ['x' => 0, 'y' => 2700, 'width' => 1440, 'height' => 80]],
        ]);

        $this->get('/sections/navbar')
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('sections.items.0.preview.width', 1440)
                ->where('sections.items.0.preview.height', 900)
                ->has('sections.items.0.preview.tiles', 2)
                ->where('sections.items.0.preview.tiles.0.top', -2700)
                ->where('sections.items.0.preview.tiles.1.top', 300)
                ->where('sections.items.0.preview.tiles.1.height', 1000));
    }

    // A section near the bottom moves the window up to the page's end.
    public function test_the_window_never_runs_past_the_end_of_the_page(): void
    {
        $footer = $this->type('Footer', 'footer');
        $this->publishedSection($this->publishedPage(), [
            'section_type_id' => $footer->id,
            'boxes' => ['desktop' => ['x' => 0, 'y' => 3800, 'width' => 1440, 'height' => 200]],
        ]);

        $this->get('/sections/footer')
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->has('sections.items.0.preview.tiles', 1)
                ->where('sections.items.0.preview.tiles.0.top', -100));
    }

    // ──────────────────────────────────────────────
    // 3. Sitemap
    // ──────────────────────────────────────────────
    public function test_the_sitemap_lists_sections_and_types_with_three_examples(): void
    {
        $this->examples($this->type(), 3);
        $this->examples($this->type('Thin', 'thin'), 1);

        $xml = (string) $this->get('/sitemap.xml')->getContent();

        $this->assertStringContainsString('<loc>'.route('sections.index').'</loc>', $xml);
        $this->assertStringContainsString('<loc>'.route('sections.show', ['sectionType' => 'pricing-table']).'</loc>', $xml);
        $this->assertStringNotContainsString(route('sections.show', ['sectionType' => 'thin']), $xml);
    }
}
