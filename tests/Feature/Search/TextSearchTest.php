<?php

/**
 * TextSearchTest
 *
 * Text search over screenshots (spec 006, US3): what search_text holds,
 * when it is built, which pages a word search finds, the match each card
 * gets, the backfill command and the station's text field.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. search_text   - built from copy, layout tree and station text
 * 2. Finding pages - every word in one section, the page title, never
 *                    the meta or the website, hidden sections never,
 *                    filters still apply
 * 3. Card match    - link to the section anchor, a snippet, preview
 * 4. Backfill      - sections:index-text
 * 5. Station       - structured_data.text is stored, over 5,000 refused
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Search;

use App\Models\Section;
use App\Models\Website;
use App\Services\PublicSite\SectionTextSearch;
use App\Support\SectionText;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesPublicPages;
use Tests\Concerns\InteractsWithStation;
use Tests\TestCase;

class TextSearchTest extends TestCase
{
    use CreatesPublicPages;
    use InteractsWithStation;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    // ──────────────────────────────────────────────
    // 1. search_text
    // ──────────────────────────────────────────────
    public function test_search_text_holds_the_copy_layout_text_and_station_text_once(): void
    {
        // Arrange
        $section = $this->publishedSection($this->publishedPage(), [
            'title' => null,
            'description' => null,
            'structured_data' => [
                'copy' => ['headings' => ['Simple pricing'], 'buttons' => ['Start free']],
                'layout' => ['tree' => ['type' => 'box', 'children' => [
                    ['type' => 'heading', 'text' => 'Simple pricing', 'style' => ['color' => '#635bff']],
                    ['type' => 'image', 'alt' => 'Card reader', 'src' => 'https://example.test/a.png'],
                ]]],
                'text' => 'Simple pricing No setup fees',
            ],
        ]);

        // Assert: headings first, a phrase already there is not added
        // again, and no colours or image addresses
        $this->assertSame('Simple pricing Start free Simple pricing No setup fees Card reader', $section->search_text);
    }

    public function test_search_text_follows_edits_to_the_words(): void
    {
        // Arrange
        $section = $this->publishedSection($this->publishedPage(), ['title' => 'Old words']);

        // Act
        $section->update(['title' => 'New words']);

        // Assert
        $this->assertStringContainsString('New words', (string) $section->fresh()?->search_text);
        $this->assertStringNotContainsString('Old words', (string) $section->fresh()?->search_text);
    }

    public function test_the_snippet_starts_near_the_first_word_found(): void
    {
        $text = str_repeat('filler ', 30).'Pay as you go pricing for every team';

        $snippet = SectionTextSearch::snippet($text, ['pricing']);

        $this->assertStringStartsWith('...', $snippet);
        $this->assertStringContainsString('Pay as you go pricing', $snippet);
        $this->assertLessThanOrEqual(150, mb_strlen($snippet));
    }

    // ──────────────────────────────────────────────
    // 2. Finding pages
    // ──────────────────────────────────────────────
    public function test_every_word_must_be_in_the_same_section(): void
    {
        // Arrange: one page says both words in one section, another
        // splits them over two sections.
        $match = $this->publishedPage();
        $this->publishedSection($match, ['structured_data' => ['text' => 'Start your free trial today']]);
        $split = $this->publishedPage();
        $this->publishedSection($split, ['structured_data' => ['text' => 'Free for students']]);
        $this->publishedSection($split, ['structured_data' => ['text' => 'Trial ends in 14 days']]);

        // Act + Assert
        $this->get('/pages?q=free+trial')
            ->assertInertia(fn (Assert $page) => $page
                ->where('pages.total', 1)
                ->where('pages.items.0.id', $match->id));
    }

    public function test_the_page_title_and_saved_name_are_searched_but_not_the_meta(): void
    {
        // Arrange
        $byTitle = $this->publishedPage(['title' => 'Payments for platforms']);
        $byOriginal = $this->publishedPage(['original_title' => 'Checkout for marketplaces']);
        // The meta description is invisible on the page, so a match there
        // could never be shown to the person (2026-12-12 audit).
        $this->publishedPage(['meta_description' => 'Accept payments online in minutes.']);

        // Act + Assert
        $this->get('/pages?q=payments')
            ->assertInertia(fn (Assert $page) => $page->where('pages.total', 1)->where('pages.items.0.id', $byTitle->id));
        $this->get('/pages?q=marketplaces')
            ->assertInertia(fn (Assert $page) => $page->where('pages.total', 1)->where('pages.items.0.id', $byOriginal->id));
    }

    public function test_the_website_description_does_not_bring_along_its_pages(): void
    {
        // Arrange: a site whose description says "pricing", with a page
        // that never says it.
        $website = Website::factory()->published()->create(['description' => 'Online pricing for every business']);
        $this->publishedSection($this->publishedPage(website: $website), ['title' => null, 'description' => null, 'structured_data' => ['text' => 'Welcome']]);

        // Act + Assert
        $this->get('/pages?q=pricing')->assertInertia(fn (Assert $page) => $page->where('pages.total', 0));
    }

    public function test_hidden_and_unpublished_sections_are_never_found(): void
    {
        // Arrange
        $this->publishedSection($this->publishedPage(), ['structured_data' => ['text' => 'Secret roadmap'], 'is_hidden' => true]);
        // The factory's published state runs after the attributes, so the
        // unpublished one is cleared after it is saved.
        $draft = $this->publishedSection($this->publishedPage(), ['structured_data' => ['text' => 'Secret roadmap']]);
        $draft->forceFill(['published_at' => null])->save();

        // Act + Assert
        $this->get('/pages?q=roadmap')->assertInertia(fn (Assert $page) => $page->where('pages.total', 0));
        $this->getJson('/search/preview?q=roadmap')->assertJsonPath('total', 0);
    }

    public function test_other_filters_still_apply_to_a_word_search(): void
    {
        // Arrange
        $stripe = Website::factory()->published()->create(['slug' => 'stripe']);
        $match = $this->publishedPage(website: $stripe);
        $this->publishedSection($match, ['structured_data' => ['text' => 'Invoices sent for you']]);
        $this->publishedSection($this->publishedPage(), ['structured_data' => ['text' => 'Invoices sent for you']]);

        // Act + Assert
        $this->get('/pages?q=invoices&site=stripe')
            ->assertInertia(fn (Assert $page) => $page->where('pages.total', 1)->where('pages.items.0.id', $match->id));
    }

    // ──────────────────────────────────────────────
    // 3. Card match
    // ──────────────────────────────────────────────
    public function test_a_card_opens_on_the_first_matching_section_and_quotes_it(): void
    {
        // Arrange: the second and third sections both match; the second wins.
        $page = $this->publishedPage();
        $this->publishedSection($page, ['position' => 1, 'slug' => 'hero', 'structured_data' => ['text' => 'Welcome']]);
        $this->publishedSection($page, ['position' => 2, 'slug' => 'pricing', 'title' => null, 'description' => null, 'structured_data' => ['text' => 'Usage based billing for teams']]);
        $this->publishedSection($page, ['position' => 3, 'slug' => 'faq', 'structured_data' => ['text' => 'How does billing work?']]);

        // Act + Assert
        $this->get('/pages?q=billing')
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('pages.items.0.match.section', 'pricing')
                ->where('pages.items.0.match.snippet', 'Usage based billing for teams')
                ->where('pages.items.0.match.count', 2)
                ->where('pages.items.0.match.reason', 'sections')
                ->where('pages.items.0.url', fn (string $url) => str_ends_with($url, '?q=billing#pricing')));

        $this->getJson('/search/preview?q=billing')
            ->assertJsonPath('items.0.match.section', 'pricing');
    }

    public function test_cards_have_no_match_without_a_search(): void
    {
        $this->publishedSection($this->publishedPage(), ['structured_data' => ['text' => 'Billing']]);

        $this->get('/pages')
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('pages.items.0.match', null)
                ->where('pages.items.0.url', fn (string $url) => ! str_contains($url, '#')));
    }

    // ──────────────────────────────────────────────
    // 4. Backfill
    // ──────────────────────────────────────────────
    public function test_index_text_fills_sections_saved_before_the_column(): void
    {
        // Arrange: blank the column the way an older row has it
        $section = $this->publishedSection($this->publishedPage(), [
            'structured_data' => ['copy' => ['headings' => ['Built for builders']]],
        ]);
        Section::query()->whereKey($section->id)->update(['search_text' => null]);

        // Act
        $this->artisan('sections:index-text', ['--missing' => true])
            ->expectsOutputToContain('Indexed the text of 1 section(s).')
            ->assertSuccessful();

        // Assert
        $this->assertSame(SectionText::build($section), $section->fresh()?->search_text);
        $this->assertStringContainsString('Built for builders', (string) $section->fresh()?->search_text);
    }

    // ──────────────────────────────────────────────
    // 5. Station
    // ──────────────────────────────────────────────
    public function test_the_station_text_is_stored_and_searchable(): void
    {
        // Arrange
        $this->seed(TaxonomySeeder::class);
        Queue::fake();
        $result = $this->validResult();
        $result['sections'][1]['structured_data']['text'] = 'Plans for every stage of your company';
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();

        // Act
        $this->postJson("/api/station/pages/{$page->id}/result", $result, $headers)->assertOk();

        // Assert
        $section = $page->sections()->where('position', 2)->firstOrFail();
        $this->assertStringContainsString('every stage of your company', (string) $section->search_text);
    }

    public function test_station_text_over_5000_characters_is_refused(): void
    {
        // Arrange
        $this->seed(TaxonomySeeder::class);
        $result = $this->validResult();
        $result['sections'][1]['structured_data']['text'] = str_repeat('a', 5001);
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();

        // Act + Assert
        $this->postJson("/api/station/pages/{$page->id}/result", $result, $headers)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sections.1.structured_data');
    }
}
