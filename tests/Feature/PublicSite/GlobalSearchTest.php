<?php

/**
 * GlobalSearchTest
 *
 * The global search dialog's backend (spec 005): the new filters on
 * /pages, the word search in screenshots, the device switch for cards,
 * and the /search/suggest and /search/preview JSON.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. New filters  - website, section type, keyword (approved only)
 * 2. Word search  - section copy on /pages, website only on /sites
 * 3. Device       - the picked device's card, fallback to another
 * 4. Suggest      - groups, counts with picked filters, scope, browse,
 *                   industries found by their parent's name, fonts (spec 006)
 * 5. Preview      - total and three cards, hidden sites stay hidden
 * 6. Validation   - bad scope, bad device, long words
 * ---------------------------------------------------------
 */

namespace Tests\Feature\PublicSite;

use App\Enums\KeywordStatus;
use App\Models\Font;
use App\Models\Industry;
use App\Models\Keyword;
use App\Models\Page;
use App\Models\SectionType;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesPublicPages;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    use CreatesPublicPages;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    // ──────────────────────────────────────────────
    // 1. New filters
    // ──────────────────────────────────────────────
    public function test_pages_filter_by_website(): void
    {
        // Arrange
        $stripe = Website::factory()->published()->create(['slug' => 'stripe', 'name' => 'Stripe']);
        $match = $this->publishedPage(website: $stripe);
        $this->publishedPage();

        // Act + Assert
        $this->get('/pages?site=stripe')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('pages.total', 1)
                ->where('pages.items.0.id', $match->id)
                ->where('filters.active.site.0.name', 'Stripe'));
    }

    public function test_an_unpublished_website_cannot_be_used_as_a_filter(): void
    {
        // Arrange: the site is in review, so its slug in a URL is ignored
        // and the list stays unfiltered instead of revealing it.
        Website::factory()->create(['slug' => 'secret']);
        $this->publishedPage();

        // Act + Assert
        $this->get('/pages?site=secret')
            ->assertInertia(fn (Assert $page) => $page
                ->where('pages.total', 1)
                ->where('filters.active.site', []));
    }

    public function test_pages_filter_by_section_type_on_visible_sections_only(): void
    {
        // Arrange
        $hero = SectionType::factory()->create(['slug' => 'hero', 'name' => 'Hero']);
        $match = $this->publishedPage();
        $this->publishedSection($match, ['section_type_id' => $hero->id]);
        $hiddenOnly = $this->publishedPage();
        $this->publishedSection($hiddenOnly, ['section_type_id' => $hero->id, 'is_hidden' => true]);

        // Act + Assert
        $this->get('/pages?section=hero')
            ->assertInertia(fn (Assert $page) => $page
                ->where('pages.total', 1)
                ->where('pages.items.0.id', $match->id));
    }

    public function test_pages_filter_by_approved_keyword(): void
    {
        // Arrange
        $toggle = Keyword::factory()->create(['slug' => 'monthly-yearly-toggle', 'status' => KeywordStatus::Approved]);
        $pending = Keyword::factory()->create(['slug' => 'pending-word', 'status' => KeywordStatus::Pending]);
        $match = $this->publishedPage();
        $section = $this->publishedSection($match);
        $section->keywords()->attach([$toggle->id, $pending->id]);
        $this->publishedPage();

        // Act + Assert
        $this->get('/pages?keyword=monthly-yearly-toggle')
            ->assertInertia(fn (Assert $page) => $page->where('pages.total', 1));
        $this->get('/pages?keyword=pending-word')
            ->assertInertia(fn (Assert $page) => $page
                ->where('pages.total', 2)
                ->where('filters.active.keyword', []));
    }

    // ──────────────────────────────────────────────
    // 2. Word search
    // ──────────────────────────────────────────────
    public function test_word_search_on_pages_reads_section_copy(): void
    {
        // Arrange
        $match = $this->publishedPage();
        $this->publishedSection($match, ['structured_data' => ['copy' => ['Pay as you go pricing']]]);
        $hidden = $this->publishedPage();
        $this->publishedSection($hidden, ['structured_data' => ['copy' => ['Pay as you go']], 'is_hidden' => true]);
        $this->publishedPage();

        // Act + Assert
        $this->get('/pages?q=pay+as+you+go')
            ->assertInertia(fn (Assert $page) => $page
                ->where('pages.total', 1)
                ->where('pages.items.0.id', $match->id)
                ->where('search', 'pay as you go'));
    }

    public function test_word_search_on_sites_still_reads_the_website_only(): void
    {
        // Arrange: the words only appear inside a section.
        $page = $this->publishedPage();
        $this->publishedSection($page, ['title' => 'Zebra checkout']);

        // Act + Assert
        $this->get('/sites?q=zebra')
            ->assertInertia(fn (Assert $site) => $site->where('sites.total', 0));
    }

    // ──────────────────────────────────────────────
    // 3. Device
    // ──────────────────────────────────────────────
    public function test_cards_use_the_picked_device_and_fall_back_when_missing(): void
    {
        // Arrange
        $withMobile = $this->publishedPage();
        $images = $withMobile->images;
        $images['mobile'] = ['width' => 390, 'height' => 2000, 'tiles' => [], 'card' => "sites/{$withMobile->website_id}/pages/{$withMobile->id}/card-mobile.avif"];
        $withMobile->forceFill(['images' => $images, 'published_at' => now()->addMinute()])->save();
        $desktopOnly = $this->publishedPage();

        // Act + Assert
        $this->get('/pages?device=mobile')
            ->assertInertia(fn (Assert $page) => $page
                ->where('device', 'mobile')
                ->where('pages.items.0.image.src', fn (string $src) => str_contains($src, 'card-mobile.avif'))
                ->where('pages.items.1.image.src', fn (string $src) => str_contains($src, "pages/{$desktopOnly->id}/card.avif")));
    }

    // ──────────────────────────────────────────────
    // 4. Suggest
    // ──────────────────────────────────────────────
    public function test_suggest_groups_matches_and_adds_the_words_row(): void
    {
        // Arrange
        $pricing = SectionType::factory()->create(['slug' => 'pricing-table', 'name' => 'Pricing table']);
        $page = $this->publishedPage([], Website::factory()->published()->create(['name' => 'Priceline', 'slug' => 'priceline']));
        $this->publishedSection($page, ['section_type_id' => $pricing->id, 'title' => 'Simple pricing']);

        // Act
        $response = $this->getJson('/search/suggest?term=pri')->assertOk();

        // Assert
        $groups = collect($response->json('groups'))->keyBy('key');
        $this->assertSame('text', $response->json('groups.0.key'));
        $this->assertSame(1, $groups['text']['items'][0]['count']);
        $this->assertSame('Pricing table', $groups['section']['items'][0]['label']);
        $this->assertSame('pricing-table', $groups['section']['items'][0]['value']);
        $this->assertSame('Priceline', $groups['site']['items'][0]['label']);
        $this->assertNull($response->json('browse'));
    }

    public function test_suggest_offers_fonts_and_the_preview_takes_a_font(): void
    {
        // Arrange
        $inter = Font::findOrMake('Inter', 'google');
        $page = $this->publishedPage();
        $page->fonts()->attach($inter, ['role' => 'body', 'weights' => '[400]', 'uses' => 5]);
        $this->publishedPage();

        // Act
        $groups = collect($this->getJson('/search/suggest?term=int')->assertOk()->json('groups'))->keyBy('key');

        // Assert
        $this->assertSame('Inter', $groups['font']['items'][0]['label']);
        $this->assertSame('Fonts', $groups['font']['title']);
        $this->getJson('/search/preview?font=inter')->assertOk()->assertJsonPath('total', 1);
    }

    public function test_suggest_finds_industries_by_their_parent_name(): void
    {
        // Arrange: Linear is tagged with a child of "SaaS and software".
        $saas = Industry::factory()->create(['name' => 'SaaS and software', 'slug' => 'saas-and-software']);
        $projects = Industry::factory()->create(['name' => 'Project management', 'slug' => 'project-management', 'parent_id' => $saas->id]);
        $linear = Website::factory()->published()->create(['slug' => 'linear', 'name' => 'Linear', 'industry_id' => $projects->id]);
        $this->publishedPage(website: $linear);

        // Act
        $response = $this->getJson('/search/suggest?term=saas&scope=industry')->assertOk();

        // Assert: the parent comes first, then its child found by the
        // parent's name.
        $labels = collect($response->json('groups.0.items'))->pluck('label')->all();
        $this->assertSame(['SaaS and software', 'Project management'], $labels);
    }

    public function test_suggest_counts_respect_picked_filters_and_hide_zero(): void
    {
        // Arrange: Hero exists only on Stripe; with Linear picked it has no
        // results, so it must not be suggested.
        $hero = SectionType::factory()->create(['slug' => 'hero', 'name' => 'Hero']);
        $stripe = Website::factory()->published()->create(['slug' => 'stripe', 'name' => 'Stripe']);
        Website::factory()->published()->create(['slug' => 'linear', 'name' => 'Linear']);
        $this->publishedSection($this->publishedPage(website: $stripe), ['section_type_id' => $hero->id]);
        $this->publishedPage(website: Website::where('slug', 'linear')->first());

        // Act + Assert
        $this->getJson('/search/suggest?term=her&site=stripe')
            ->assertJsonPath('groups.1.items.0.count', 1);
        $groups = collect($this->getJson('/search/suggest?term=her&site=linear')->json('groups'))->pluck('key')->all();
        $this->assertNotContains('section', $groups);
    }

    public function test_suggest_with_a_scope_lists_that_type_only(): void
    {
        // Arrange
        $page = $this->publishedPage();
        foreach (['Hero', 'Footer'] as $name) {
            $type = SectionType::factory()->create(['name' => $name, 'slug' => strtolower($name)]);
            $this->publishedSection($page, ['section_type_id' => $type->id]);
        }

        // Act
        $response = $this->getJson('/search/suggest?scope=section')->assertOk();

        // Assert
        $this->assertCount(1, $response->json('groups'));
        $this->assertSame(['Footer', 'Hero'], collect($response->json('groups.0.items'))->pluck('label')->sort()->values()->all());
    }

    public function test_suggest_with_nothing_typed_returns_the_browse_view(): void
    {
        // Arrange
        $site = Website::factory()->published()->create(['name' => 'Stripe', 'slug' => 'stripe']);
        $this->publishedPage(website: $site);
        Website::factory()->create(['name' => 'Hidden']);

        // Act
        $response = $this->getJson('/search/suggest')->assertOk();

        // Assert
        $this->assertSame([], $response->json('groups'));
        $this->assertSame(['Stripe'], collect($response->json('browse.websites'))->pluck('name')->all());
    }

    public function test_browse_view_leaves_out_values_already_picked(): void
    {
        // Arrange: two section types on one page, Hero already a pill.
        $page = $this->publishedPage();
        foreach (['Hero', 'Footer'] as $name) {
            $type = SectionType::factory()->create(['name' => $name, 'slug' => strtolower($name)]);
            $this->publishedSection($page, ['section_type_id' => $type->id]);
        }

        // Act
        $response = $this->getJson('/search/suggest?section=hero')->assertOk();

        // Assert
        $sections = collect($response->json('browse.pills'))->firstWhere('key', 'section');
        $this->assertSame(['Footer'], collect($sections['items'])->pluck('name')->all());
    }

    // ──────────────────────────────────────────────
    // 5. Preview
    // ──────────────────────────────────────────────
    public function test_preview_returns_the_total_and_three_newest_cards(): void
    {
        // Arrange
        $site = Website::factory()->published()->create(['slug' => 'stripe']);
        foreach (range(1, 4) as $minutes) {
            $this->publishedPage(['published_at' => now()->subMinutes($minutes)], $site);
        }
        $this->publishedPage();
        Page::factory()->inReview()->for($site)->create();

        // Act + Assert
        $this->getJson('/search/preview?site=stripe&device=desktop')
            ->assertOk()
            ->assertJsonPath('total', 4)
            ->assertJsonCount(3, 'items');
    }

    // ──────────────────────────────────────────────
    // 6. Validation
    // ──────────────────────────────────────────────
    public function test_bad_input_is_rejected(): void
    {
        $this->getJson('/search/suggest?scope=password')->assertUnprocessable();
        $this->getJson('/search/preview?device=watch')->assertUnprocessable();
        $this->getJson('/search/suggest?term='.str_repeat('a', 101))->assertUnprocessable();
        $this->getJson('/search/suggest?site[]=a&site[0][x]=b')->assertUnprocessable();
    }
}
