<?php

/**
 * HomeAndWebsiteTest
 *
 * The home page and the website page (spec 002, FR-001 and US1b), the
 * public navigation, and the removed section URLs (US4).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Home          - newest sites, cover page, no in-review site, font origin
 * 2. Website page  - only published pages, 404 for unpublished or empty
 * 3. Removed URLs  - section hub and section pages are 404, no links to them
 * ---------------------------------------------------------
 */

namespace Tests\Feature\PublicSite;

use App\Http\Presenters\PageCardPresenter;
use App\Models\Page;
use App\Models\PageType;
use App\Models\SectionType;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesPublicPages;
use Tests\TestCase;

class HomeAndWebsiteTest extends TestCase
{
    use CreatesPublicPages;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    // ──────────────────────────────────────────────
    // 1. Home
    // ──────────────────────────────────────────────
    public function test_home_shows_the_newest_published_sites(): void
    {
        // Arrange - an older site with two pages, a newer one with one, and
        // a site whose only page is still in review
        // published() sets published_at in afterMaking, so the date is
        // moved back after creation.
        $older = Website::factory()->published()->create();
        $older->forceFill(['published_at' => now()->subDay()])->save();
        $this->publishedPage(website: $older);
        $this->publishedPage(website: $older);
        $newer = Website::factory()->published()->create();
        $newer->forceFill(['icon_path' => "sites/{$newer->id}/icon.png"])->save();
        $this->publishedPage(website: $newer);
        Page::factory()->inReview()->for(Website::factory()->published())->create();

        // Act + Assert
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->component('home')
                ->has('sites', 2)
                ->where('sites.0.id', $newer->id)
                ->where('sites.0.pageCount', 1)
                ->where('sites.0.icon', fn (?string $icon) => str_ends_with((string) $icon, "sites/{$newer->id}/icon.png"))
                ->where('sites.1.id', $older->id)
                ->where('sites.1.pageCount', 2)
                ->where('sites.1.icon', null)
                ->where('sites.1.image', fn ($image) => $image !== null)
                ->where('total', 2)
                ->where('pageTotal', 3)
                ->missing('pages'));
    }

    public function test_the_site_card_uses_the_home_page_as_cover(): void
    {
        // Arrange - the pricing page is published first, the home page later
        $website = Website::factory()->published()->create();
        $pricing = PageType::factory()->create(['name' => 'Pricing', 'slug' => 'pricing', 'position' => 4]);
        $home = PageType::factory()->create(['name' => 'Home', 'slug' => 'home', 'position' => 1]);
        $this->publishedPage(['page_type_id' => $pricing->id, 'path' => '/pricing'], $website);
        $homePage = $this->publishedPage(['page_type_id' => $home->id, 'path' => '/'], $website);

        // Act + Assert
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('sites.0.image.src', PageCardPresenter::card($homePage)['src'] ?? null));
    }

    public function test_hero_fills_two_rings_with_distinct_public_pages(): void
    {
        // One website supplies its cover and enough internal pages for both rings.
        $website = Website::factory()->published()->create();
        for ($i = 1; $i <= 26; $i++) {
            $this->publishedPage(['path' => "/example-{$i}"], $website);
        }
        $hidden = $this->publishedPage(website: $website);
        $hidden->forceFill(['published_at' => null])->save();

        $props = $this->get('/')->assertOk()->viewData('page')['props'];
        $images = $props['heroScreenshots'];
        $this->assertCount(24, array_unique($images));
        $this->assertCount(24, $images);
        $this->assertSame($props['sites'][0]['image']['src'], $images[0]);
        $this->assertNotContains(PageCardPresenter::card($hidden)['src'], $images);
    }

    public function test_admin_toolbar_opens_the_current_record_and_dashboard(): void
    {
        $page = $this->publishedPage();
        $site = $page->website;
        $this->actingAs(User::factory()->admin()->create());
        $this->get('/')->assertInertia(fn (Assert $view) => $view
            ->where('adminToolbar.dashboard', url('/admin'))
            ->where('adminToolbar.edit', null));
        $this->get("/sites/{$site->slug}")->assertInertia(fn (Assert $view) => $view
            ->where('adminToolbar.edit.href', url("/admin/websites/{$site->id}/edit")));
        $this->get("/sites/{$site->slug}/{$page->slug}")->assertInertia(fn (Assert $view) => $view
            ->where('adminToolbar.edit.href', url("/admin/pages/{$page->id}/review")));
    }

    public function test_toolbar_is_only_shared_with_verified_admins(): void
    {
        $hidden = fn (Assert $view) => $view->where('adminToolbar', null);
        $this->get('/')->assertInertia($hidden);
        foreach ([User::factory(), User::factory()->editor(), User::factory()->admin()->unverified()] as $factory) {
            $this->actingAs($factory->create())->get('/')->assertInertia($hidden);
        }
    }

    public function test_brand_font_loads_from_the_app_origin(): void
    {
        // The @font-face file must come from public/, never from the Vite
        // dev server, or the font 404s in development.
        $this->get('/')
            ->assertOk()
            ->assertSee('href="'.asset('fonts/general-sans.css').'"', false);
    }

    // ──────────────────────────────────────────────
    // 2. Website page
    // ──────────────────────────────────────────────
    public function test_the_website_page_lists_only_published_pages(): void
    {
        // Arrange
        $website = Website::factory()->published()->create();
        $this->publishedPage(website: $website);
        $this->publishedPage(website: $website);
        Page::factory()->inReview()->for($website)->create();

        // Act + Assert
        $this->get("/sites/{$website->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->component('sites/show')
                ->where('website.name', $website->name)
                ->where('website.icon', null)
                ->has('pages', 2));
    }

    public function test_the_website_page_groups_pages_into_categories_with_their_paths(): void
    {
        // Arrange - two landing pages, one blog page, one page with no type
        $home = PageType::factory()->create(['slug' => 'home']);
        $product = PageType::factory()->create(['slug' => 'product-and-features']);
        $blog = PageType::factory()->create(['slug' => 'blog-index']);
        $website = Website::factory()->published()->create();
        $this->publishedPage(['path' => '/', 'page_type_id' => $home->id], $website);
        $this->publishedPage(['path' => '/features', 'page_type_id' => $product->id], $website);
        $this->publishedPage(['path' => '/blog', 'page_type_id' => $blog->id], $website);

        // Act + Assert - categories follow the fixed order, with counts
        $this->get("/sites/{$website->slug}")
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('categories', [
                    ['slug' => 'landing', 'name' => 'Landing pages', 'count' => 2],
                    ['slug' => 'blog', 'name' => 'Blog', 'count' => 1],
                ])
                ->where('pages.0.path', '/')
                ->where('pages.0.category', 'landing')
                ->where('pages.2.category', 'blog'));
    }

    public function test_unpublished_or_empty_websites_are_a_404(): void
    {
        $unpublished = Website::factory()->create();
        $empty = Website::factory()->published()->create();
        Page::factory()->inReview()->for($empty)->create();

        $this->get("/sites/{$unpublished->slug}")->assertNotFound();
        $this->get("/sites/{$empty->slug}")->assertNotFound();
        $this->get('/sites/nope')->assertNotFound();
    }

    // ──────────────────────────────────────────────
    // 3. Removed URLs
    // ──────────────────────────────────────────────
    // Philippe's decision (2026-12-10): sections have no URL of their
    // own. The site has not launched, so there are no redirects.
    public function test_section_hub_and_section_pages_are_gone(): void
    {
        // Arrange
        SectionType::factory()->create(['slug' => 'pricing-table']);
        $page = $this->publishedPage();
        $section = $this->publishedSection($page, ['slug' => 'hero']);

        // Act + Assert
        $this->get('/sections')->assertNotFound();
        $this->get('/sections/pricing-table')->assertNotFound();
        $this->get("/sites/{$page->website->slug}/{$page->slug}/{$section->slug}")->assertNotFound();
    }

    public function test_no_public_page_links_to_a_section_url(): void
    {
        $page = $this->publishedPage();
        $this->publishedSection($page);

        foreach (['/', '/pages', "/sites/{$page->website->slug}", "/sites/{$page->website->slug}/{$page->slug}"] as $url) {
            $content = (string) $this->get($url)->assertOk()->getContent();
            // Links appear raw in HTML and with escaped slashes in the
            // Inertia page JSON. Image paths on the storage disk are fine.
            $this->assertStringNotContainsString(url('/sections'), $content, $url);
            $this->assertStringNotContainsString(str_replace('/', '\\/', url('/sections')), $content, $url);
            $this->assertStringNotContainsString('href="/sections', $content, $url);
        }
    }
}
