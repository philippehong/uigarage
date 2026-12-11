<?php

/**
 * SiteBrowseTest
 *
 * The Sites list at /sites (spec 004): only published websites with a
 * public page, search, the shared filters with several values, counts
 * per website, and the SEO rules.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Listing - visible sites only, newest first, card shape
 * 2. Search  - name, domain and industry; wildcards are literal
 * 3. Filters - several values, counts count websites, page type
 * 4. SEO     - noindex when filtered or searched
 * ---------------------------------------------------------
 */

namespace Tests\Feature\PublicSite;

use App\Enums\ColorBucketKind;
use App\Models\ColorBucket;
use App\Models\Industry;
use App\Models\Page;
use App\Models\PageType;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesPublicPages;
use Tests\TestCase;

class SiteBrowseTest extends TestCase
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
    public function test_only_published_sites_with_a_public_page_are_listed_newest_first(): void
    {
        // Arrange
        $older = Website::factory()->published()->create(['name' => 'Older']);
        $older->forceFill(['published_at' => now()->subWeek()])->save();
        $this->publishedPage(website: $older);
        $newer = Website::factory()->published()->create(['name' => 'Newer']);
        $this->publishedPage(website: $newer);
        $this->publishedPage(['path' => '/pricing'], $newer);
        Page::factory()->inReview()->for(Website::factory()->published())->create();
        Website::factory()->create();

        // Act + Assert
        $this->get('/sites')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('sites/index')
                ->where('sites.total', 2)
                ->where('sites.items.0.id', $newer->id)
                ->where('sites.items.0.pageCount', 2)
                ->where('sites.items.0.url', route('sites.show', ['website' => $newer->slug]))
                ->where('sites.items.1.id', $older->id)
                ->where('search', null));
    }

    // ──────────────────────────────────────────────
    // 2. Search
    // ──────────────────────────────────────────────
    public function test_search_matches_name_domain_and_industry(): void
    {
        // Arrange
        $fintech = Industry::factory()->create(['name' => 'Fintech', 'parent_id' => null]);
        $stripe = Website::factory()->published()->create(['name' => 'Stripe', 'domain' => 'stripe.com', 'industry_id' => $fintech->id]);
        $this->publishedPage(website: $stripe);
        $linear = Website::factory()->published()->create(['name' => 'Linear', 'domain' => 'linear.app']);
        $this->publishedPage(website: $linear);

        // Act + Assert - by name, by domain, by industry
        foreach (['strip', 'stripe.com', 'fintech'] as $q) {
            $this->get('/sites?q='.urlencode($q))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('sites.total', 1)
                    ->where('sites.items.0.id', $stripe->id)
                    ->where('search', $q));
        }
    }

    public function test_like_wildcards_in_the_search_are_literal(): void
    {
        $this->publishedPage(website: Website::factory()->published()->create(['name' => 'Acme']));

        $this->get('/sites?q=%25')
            ->assertInertia(fn (Assert $page) => $page->where('sites.total', 0));
    }

    // ──────────────────────────────────────────────
    // 3. Filters
    // ──────────────────────────────────────────────
    public function test_filters_take_several_values_and_count_websites(): void
    {
        // Arrange - one site with two blue pages, one green site, one plain
        $blue = ColorBucket::factory()->create(['kind' => ColorBucketKind::Hue, 'slug' => 'blue']);
        $green = ColorBucket::factory()->create(['kind' => ColorBucketKind::Hue, 'slug' => 'green']);
        $blueSite = Website::factory()->published()->create();
        foreach (['/', '/pricing'] as $path) {
            $this->publishedSection($this->publishedPage(['path' => $path], $blueSite))->colorBuckets()->attach($blue, ['role' => 'dominant']);
        }
        $this->publishedSection($this->publishedPage())->colorBuckets()->attach($green, ['role' => 'dominant']);
        $this->publishedPage();

        // Act + Assert - Blue counts the website once, not its two pages
        $this->get('/sites')
            ->assertInertia(fn (Assert $page) => $page
                ->where('sites.total', 3)
                ->where('filters.options.colors.0.slug', 'blue')
                ->where('filters.options.colors.0.count', 1));
        $this->get('/sites?color=blue,green')
            ->assertInertia(fn (Assert $page) => $page
                ->where('sites.total', 2)
                ->has('filters.active.color', 2));
    }

    public function test_page_type_lists_sites_that_have_such_a_page(): void
    {
        $pricing = PageType::factory()->create(['slug' => 'pricing']);
        $withPricing = $this->publishedPage(['page_type_id' => $pricing->id])->website;
        $this->publishedPage();

        $this->get('/sites?type=pricing')
            ->assertInertia(fn (Assert $page) => $page
                ->where('sites.total', 1)
                ->where('sites.items.0.id', $withPricing->id));
    }

    // ──────────────────────────────────────────────
    // 4. SEO
    // ──────────────────────────────────────────────
    public function test_filtered_or_searched_lists_are_noindex(): void
    {
        config(['uigarage.public.index_threshold' => 1]);
        $this->publishedPage();

        $this->get('/sites')->assertInertia(fn (Assert $page) => $page
            ->where('seo.noindex', false)
            ->where('seo.canonical', route('sites.index')));
        $this->get('/sites?q=acme')->assertInertia(fn (Assert $page) => $page->where('seo.noindex', true));
    }
}
