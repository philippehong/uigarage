<?php

/**
 * SummariesTest
 *
 * The two-sentence TLDR on the website page and the page view.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Page TLDR    - built from type, address, sections and devices
 * 2. Website TLDR - built from industry, pages and section count
 * 3. Editor text  - a written description always wins
 * ---------------------------------------------------------
 */

namespace Tests\Feature\PublicSite;

use App\Models\Industry;
use App\Models\PageType;
use App\Models\SectionType;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesPublicPages;
use Tests\TestCase;

class SummariesTest extends TestCase
{
    use CreatesPublicPages;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function github(): Website
    {
        return Website::factory()->published()->create([
            'name' => 'GitHub',
            'domain' => 'github.com',
            'industry_id' => Industry::factory()->create(['name' => 'Developer tools'])->id,
        ]);
    }

    // ──────────────────────────────────────────────
    // 1. Page TLDR
    // ──────────────────────────────────────────────
    public function test_the_page_view_shows_a_two_sentence_tldr(): void
    {
        // Arrange
        $page = $this->publishedPage(['title' => 'GitHub Pricing', 'path' => '/pricing', 'description' => null], $this->github());
        $page->forceFill(['page_type_id' => PageType::factory()->create(['name' => 'Pricing'])->id])->save();
        $this->publishedSection($page, ['section_type_id' => SectionType::factory()->create(['name' => 'Hero'])->id]);
        $this->publishedSection($page, ['section_type_id' => SectionType::factory()->create(['name' => 'FAQ'])->id]);

        // Act + Assert - same text on the page and in the meta description
        $this->get(route('sites.page', ['website' => $page->website->slug, 'page' => $page->slug]))
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('page.description', fn (string $text) => str_starts_with($text, 'GitHub Pricing is the pricing page of GitHub, at github.com/pricing. It has 2 sections, including ')
                    && str_contains($text, 'a hero') && str_contains($text, 'an FAQ') && str_ends_with($text, 'captured on desktop.'))
                ->where('seo.description', fn (string $text) => str_starts_with($text, 'GitHub Pricing is the pricing page')));
    }

    // ──────────────────────────────────────────────
    // 2. Website TLDR
    // ──────────────────────────────────────────────
    public function test_the_website_page_shows_a_two_sentence_tldr(): void
    {
        // Arrange
        $website = $this->github();
        $home = $this->publishedPage(['path' => '/'], $website);
        $home->forceFill(['page_type_id' => PageType::factory()->create(['name' => 'Home'])->id])->save();
        $this->publishedSection($home);
        $this->publishedSection($home);
        $this->publishedSection($home, ['is_hidden' => true]);

        // Act + Assert - hidden sections are not counted
        $this->get(route('sites.show', ['website' => $website->slug]))
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('website.description', 'GitHub is a developer tools website at github.com. UI Garage has 1 of its pages, including the home page, with 2 sections outlined and tagged.')
                ->where('seo.description', fn (string $text) => str_starts_with($text, 'GitHub is a developer tools website')));
    }

    // ──────────────────────────────────────────────
    // 3. Editor text
    // ──────────────────────────────────────────────
    public function test_a_written_description_wins(): void
    {
        // Arrange
        $website = $this->github();
        $website->forceFill(['description' => 'Where developers build software.'])->save();
        $page = $this->publishedPage(['description' => 'The plans page.'], $website);

        // Act + Assert
        $this->get(route('sites.show', ['website' => $website->slug]))
            ->assertInertia(fn (Assert $inertia) => $inertia->where('website.description', 'Where developers build software.'));
        $this->get(route('sites.page', ['website' => $website->slug, 'page' => $page->slug]))
            ->assertInertia(fn (Assert $inertia) => $inertia->where('page.description', 'The plans page.'));
    }
}
