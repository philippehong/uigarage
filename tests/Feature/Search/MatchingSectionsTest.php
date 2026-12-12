<?php

/**
 * MatchingSectionsTest
 *
 * The filtered list tells the page view where the match is (2026-12-12
 * filters and search audit): cards open on the section that matched and
 * carry the filters, the page view lists every matching section with a
 * link back to the results, and the list can sort A to Z.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Cards      - title-only matches, section type, link query, device
 * 2. Page view  - matches, label, back link, device, none without filters
 * 3. Same section - every section filter must hold in one section
 * 4. Sort and options - A to Z, the Section type menu
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Search;

use App\Http\Presenters\PageCardPresenter;
use App\Models\ColorBucket;
use App\Models\Page;
use App\Models\SectionType;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesPublicPages;
use Tests\TestCase;

class MatchingSectionsTest extends TestCase
{
    use CreatesPublicPages;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    // A page with three sections; the second and third say "pricing".
    private function pricingPage(): Page
    {
        $page = $this->publishedPage();
        $this->publishedSection($page, ['position' => 1, 'slug' => 'hero', 'title' => null, 'description' => null, 'structured_data' => ['text' => 'Welcome to Acme']]);
        $this->publishedSection($page, ['position' => 2, 'slug' => 'plans', 'title' => null, 'description' => null, 'structured_data' => ['text' => 'Simple pricing for teams']]);
        $this->publishedSection($page, ['position' => 3, 'slug' => 'faq', 'title' => null, 'description' => null, 'structured_data' => ['text' => 'How does pricing work?']]);

        return $page;
    }

    // ──────────────────────────────────────────────
    // 1. Cards
    // ──────────────────────────────────────────────
    public function test_a_page_found_by_its_title_says_so_and_has_no_anchor(): void
    {
        // Arrange
        $this->publishedSection($this->publishedPage(['title' => 'Pricing']), ['title' => null, 'description' => null, 'structured_data' => ['text' => 'Welcome']]);

        // Act + Assert
        $this->get('/pages?q=pricing')
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('pages.total', 1)
                ->where('pages.items.0.match.reason', 'title')
                ->where('pages.items.0.match.section', null)
                ->where('pages.items.0.match.count', 0)
                ->where('pages.items.0.url', fn (string $url) => str_ends_with($url, '?q=pricing')));
    }

    public function test_a_section_type_filter_opens_the_card_on_that_section(): void
    {
        // Arrange
        $type = SectionType::factory()->create(['slug' => 'pricing-table']);
        $page = $this->publishedPage();
        $this->publishedSection($page, ['position' => 1, 'slug' => 'hero']);
        $this->publishedSection($page, ['position' => 2, 'slug' => 'plans', 'section_type_id' => $type->id]);

        // Act + Assert
        $this->get('/pages?section=pricing-table&device=desktop')
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('pages.items.0.match.section', 'plans')
                ->where('pages.items.0.match.snippet', null)
                ->where('pages.items.0.url', fn (string $url) => str_ends_with($url, '?section=pricing-table&device=desktop#plans')));
    }

    public function test_a_plain_list_keeps_clean_card_links(): void
    {
        $this->pricingPage();

        $this->get('/pages')
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('pages.items.0.url', fn (string $url) => ! str_contains($url, '?') && ! str_contains($url, '#')));
    }

    // ──────────────────────────────────────────────
    // 2. Page view
    // ──────────────────────────────────────────────
    public function test_the_page_view_lists_every_section_that_says_the_words(): void
    {
        // Arrange
        $page = $this->pricingPage();

        // Act + Assert: no referer, so the back link rebuilds the search.
        $this->get(PageCardPresenter::url($page).'?q=pricing&device=mobile')
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('matches.label', 'Says: pricing')
                ->where('matches.sections.0.slug', 'plans')
                ->where('matches.sections.0.snippet', 'Simple pricing for teams')
                ->where('matches.sections.1.slug', 'faq')
                ->count('matches.sections', 2)
                ->where('matches.back', route('pages.index').'?q=pricing&device=mobile')
                ->where('device', 'mobile'));
    }

    public function test_the_back_link_returns_to_our_own_list_only(): void
    {
        // Arrange
        $page = $this->pricingPage();
        $list = url('/pages?q=pricing&industry=fintech&page=2');

        // Act + Assert: our list is kept with all its filters
        $this->get(PageCardPresenter::url($page).'?q=pricing', ['referer' => $list])
            ->assertInertia(fn (Assert $inertia) => $inertia->where('matches.back', $list));

        // Another site's address is never used
        $this->get(PageCardPresenter::url($page).'?q=pricing', ['referer' => 'https://evil.example/pages?q=pricing'])
            ->assertInertia(fn (Assert $inertia) => $inertia->where('matches.back', route('pages.index').'?q=pricing'));
    }

    public function test_a_plain_visit_has_no_matches_and_no_device(): void
    {
        $page = $this->pricingPage();

        $this->get(PageCardPresenter::url($page).'?device=nonsense')
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('matches', null)
                ->where('device', null));
    }

    // ──────────────────────────────────────────────
    // 3. Same section
    // ──────────────────────────────────────────────
    public function test_every_section_filter_must_hold_in_one_section(): void
    {
        // Arrange: the blue section is not a pricing table, the pricing
        // table is not blue, the third is both.
        $type = SectionType::factory()->create(['slug' => 'pricing-table', 'name' => 'Pricing table']);
        $blue = ColorBucket::factory()->create(['slug' => 'blue', 'name' => 'Blue']);
        $page = $this->publishedPage();
        $this->publishedSection($page, ['position' => 1, 'slug' => 'hero'])->colorBuckets()->attach($blue->id, ['role' => 'background']);
        $this->publishedSection($page, ['position' => 2, 'slug' => 'plans', 'section_type_id' => $type->id]);
        $this->publishedSection($page, ['position' => 3, 'slug' => 'enterprise', 'section_type_id' => $type->id])->colorBuckets()->attach($blue->id, ['role' => 'background']);

        // Act + Assert
        $this->get(PageCardPresenter::url($page).'?section=pricing-table&color=blue')
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('matches.label', 'Pricing table, Blue')
                ->count('matches.sections', 1)
                ->where('matches.sections.0.slug', 'enterprise')
                ->where('matches.sections.0.snippet', null));
    }

    // ──────────────────────────────────────────────
    // 4. Sort and options
    // ──────────────────────────────────────────────
    public function test_the_list_sorts_a_to_z_by_website(): void
    {
        // Arrange: Zeta is published last, so it leads when newest first.
        $alpha = $this->publishedPage(website: Website::factory()->published()->create(['name' => 'Alpha']));
        $alpha->forceFill(['published_at' => now()->subDay()])->save();
        $zeta = $this->publishedPage(website: Website::factory()->published()->create(['name' => 'Zeta']));

        // Act + Assert
        $this->get('/pages')->assertInertia(fn (Assert $inertia) => $inertia
            ->where('sort', 'newest')
            ->where('pages.items.0.id', $zeta->id));
        $this->get('/pages?sort=az')->assertInertia(fn (Assert $inertia) => $inertia
            ->where('sort', 'az')
            ->where('pages.items.0.id', $alpha->id));
    }

    public function test_the_filter_bar_gets_the_section_types_with_counts(): void
    {
        // Arrange
        $type = SectionType::factory()->create(['slug' => 'pricing-table', 'name' => 'Pricing table']);
        $this->publishedSection($this->publishedPage(), ['section_type_id' => $type->id]);

        // Act + Assert
        $this->get('/pages')->assertInertia(fn (Assert $inertia) => $inertia
            ->where('filters.options.sections', fn ($options) => collect($options)->contains(fn (array $option) => $option['slug'] === 'pricing-table' && $option['count'] === 1)));
    }
}
