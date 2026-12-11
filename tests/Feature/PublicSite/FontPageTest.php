<?php

/**
 * FontPageTest
 *
 * The public font page at /fonts/{font} (spec 006, US5).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Listing  - only published sites with a public page in the font, newest first
 * 2. 404      - system fonts, fonts only on sites in review, unknown slugs
 * 3. SEO      - noindex under 3 sites, indexable from 3
 * 4. Specimen - taken from a style guide's type scale
 * ---------------------------------------------------------
 */

namespace Tests\Feature\PublicSite;

use App\Models\Font;
use App\Models\Page;
use App\Models\Website;
use App\Models\WebsiteStyleGuide;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesPublicPages;
use Tests\TestCase;

class FontPageTest extends TestCase
{
    use CreatesPublicPages;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function useFont(Page $page, Font $font): void
    {
        $page->fonts()->attach($font, ['role' => 'body', 'weights' => '[400]', 'uses' => 10]);
    }

    // A published website whose one public page uses the font.
    private function siteUsing(Font $font, int $daysAgo = 0): Website
    {
        $website = Website::factory()->published()->create(['published_at' => now()->subDays($daysAgo)]);
        $this->useFont($this->publishedPage(website: $website), $font);

        return $website;
    }

    // ──────────────────────────────────────────────
    // 1. Listing
    // ──────────────────────────────────────────────
    public function test_it_lists_the_published_sites_using_the_font_newest_first(): void
    {
        // Arrange
        $inter = Font::findOrMake('Inter', 'google');
        $older = $this->siteUsing($inter, daysAgo: 5);
        $newer = $this->siteUsing($inter, daysAgo: 1);
        $inReview = Website::factory()->create();
        $this->useFont(Page::factory()->inReview()->for($inReview)->create(), $inter);
        $this->publishedPage();

        // Act + Assert
        $this->get('/fonts/inter')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('fonts/show')
                ->where('font.name', 'Inter')
                ->where('font.source', 'Google Fonts')
                ->where('font.sourceUrl', 'https://fonts.google.com/specimen/Inter')
                ->where('font.pagesHref', route('pages.index', ['font' => 'inter']))
                ->where('sites.total', 2)
                ->where('sites.items.0.id', $newer->id)
                ->where('sites.items.1.id', $older->id));
    }

    // ──────────────────────────────────────────────
    // 2. 404
    // ──────────────────────────────────────────────
    public function test_a_system_font_is_a_404(): void
    {
        $arial = Font::findOrMake('Arial');
        $this->siteUsing($arial);

        $this->get("/fonts/{$arial->slug}")->assertNotFound();
    }

    public function test_a_font_only_on_sites_in_review_is_a_404(): void
    {
        $geist = Font::findOrMake('Geist', 'self_hosted');
        $this->useFont(Page::factory()->inReview()->for(Website::factory()->create())->create(), $geist);

        $this->get('/fonts/geist')->assertNotFound();
        $this->get('/fonts/no-such-font')->assertNotFound();
    }

    // ──────────────────────────────────────────────
    // 3. SEO
    // ──────────────────────────────────────────────
    public function test_it_is_noindex_under_three_sites(): void
    {
        $inter = Font::findOrMake('Inter', 'google');
        $this->siteUsing($inter);
        $this->siteUsing($inter);

        $this->get('/fonts/inter')->assertInertia(fn (Assert $page) => $page
            ->where('seo.noindex', true)
            ->where('seo.title', 'Websites using Inter'));

        $this->siteUsing($inter);

        $this->get('/fonts/inter')->assertInertia(fn (Assert $page) => $page
            ->where('seo.noindex', false)
            ->where('seo.canonical', route('fonts.show', ['font' => 'inter'])));
    }

    // ──────────────────────────────────────────────
    // 4. Specimen
    // ──────────────────────────────────────────────
    public function test_the_text_samples_come_from_a_guide_that_set_the_font(): void
    {
        // Arrange
        $inter = Font::findOrMake('Inter', 'google');
        $website = $this->siteUsing($inter);
        WebsiteStyleGuide::query()->create([
            'website_id' => $website->id,
            'version' => 1,
            'page_count' => 1,
            'section_count' => 1,
            'built_at' => now(),
            'data' => ['fonts' => [['name' => 'Inter', 'weights' => [400, 600]]], 'type_scale' => [
                ['role' => 'h1', 'font' => 'Georgia', 'size' => 48, 'weight' => 700, 'sample' => 'Not this one'],
                ['role' => 'body', 'font' => 'Inter', 'size' => 18, 'weight' => 400, 'line_height' => 1.5, 'letter_spacing' => 0, 'sample' => 'Plan your week'],
            ]],
        ]);

        // Act + Assert
        $this->get('/fonts/inter')->assertInertia(fn (Assert $page) => $page
            ->where('font.sourceKey', 'google')
            ->where('font.specimen.website', $website->name)
            ->where('font.specimen.weights', [400, 600])
            ->has('font.specimen.roles', 1)
            ->where('font.specimen.roles.0.role', 'body')
            ->where('font.specimen.roles.0.sample', 'Plan your week')
            ->where('font.specimen.roles.0.size', 18));
    }
}
