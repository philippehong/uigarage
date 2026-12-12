<?php

/**
 * PageViewTest
 *
 * The page view at /sites/{website}/{page} (spec 002, US2 and US3):
 * visibility, the props shape, hidden sections, the Copy prompt payload
 * and that no master path ever reaches a public response.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Visibility - 404 for in review, rejected, other website, unpublished website
 * 2. Props      - tiles, sections in order, boxes, images, tags
 * 3. Hidden     - hidden sections are not outlined, listed or copyable
 * 4. Copy       - payload contract, version 1, no paths or ids
 * 5. Privacy    - no master path in any public page
 * 6. Facets     - categories grouped under their titles (spec 004)
 * 7. Siblings   - previous and next public page of the website
 * 8. Page names
 * 9. Social     - OG card from our stored copy, null without data (spec 006)
 * ---------------------------------------------------------
 */

namespace Tests\Feature\PublicSite;

use App\Models\Capture;
use App\Models\Industry;
use App\Models\Keyword;
use App\Models\Page;
use App\Models\PageType;
use App\Models\SectionType;
use App\Models\Style;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesPublicPages;
use Tests\TestCase;

class PageViewTest extends TestCase
{
    use CreatesPublicPages;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function urlOf(Page $page): string
    {
        return "/sites/{$page->website->slug}/{$page->slug}";
    }

    // ──────────────────────────────────────────────
    // 1. Visibility
    // ──────────────────────────────────────────────
    public function test_only_publicly_visible_pages_answer(): void
    {
        // Arrange
        $visible = $this->publishedPage();
        $inReview = Page::factory()->inReview()->for(Website::factory()->published())->create();
        $rejected = Page::factory()->for(Website::factory()->published())->create(['status' => 'rejected']);
        $unpublishedSite = Page::factory()->published()->for(Website::factory())->create();
        $other = Website::factory()->published()->create();

        // Act + Assert
        $this->get($this->urlOf($visible))->assertOk();
        $this->get($this->urlOf($inReview))->assertNotFound();
        $this->get($this->urlOf($rejected))->assertNotFound();
        $this->get($this->urlOf($unpublishedSite))->assertNotFound();
        $this->get("/sites/{$other->slug}/{$visible->slug}")->assertNotFound();
    }

    // ──────────────────────────────────────────────
    // 2. Props
    // ──────────────────────────────────────────────
    public function test_it_renders_tiles_and_sections_in_order(): void
    {
        // Arrange
        $page = $this->publishedPage();
        $hero = SectionType::factory()->create(['name' => 'Hero', 'slug' => 'hero']);
        $second = $this->publishedSection($page, ['position' => 2, 'slug' => 'pricing-table']);
        $first = $this->publishedSection($page, [
            'position' => 1,
            'slug' => 'hero',
            'section_type_id' => $hero->id,
            'boxes' => ['desktop' => ['x' => 0, 'y' => 0, 'width' => 1440, 'height' => 900]],
        ]);

        // Act + Assert
        $this->get($this->urlOf($page))
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->component('sites/page')
                ->has('page.devices', 1)
                ->where('page.devices.0.device', 'desktop')
                ->where('page.devices.0.width', 1440)
                ->where('page.devices.0.height', 4000)
                ->has('page.devices.0.tiles', 2)
                ->where('page.devices.0.tiles.1.top', 3000)
                ->has('page.sections', 2)
                ->where('page.sections.0.slug', $first->slug)
                ->where('page.sections.0.type.name', 'Hero')
                ->where('page.sections.0.boxes.desktop.height', 900)
                ->where('page.sections.1.slug', $second->slug)
                ->has('page.sections.0.images.desktop.src')
                ->where('seo.canonical', url($this->urlOf($page))));
    }

    // ──────────────────────────────────────────────
    // 3. Hidden
    // ──────────────────────────────────────────────
    public function test_hidden_sections_are_left_out(): void
    {
        $page = $this->publishedPage();
        $this->publishedSection($page, ['slug' => 'visible']);
        $this->publishedSection($page, ['slug' => 'secret', 'is_hidden' => true]);

        $response = $this->get($this->urlOf($page))->assertOk();

        $response->assertInertia(fn (Assert $inertia) => $inertia
            ->has('page.sections', 1)
            ->where('page.sections.0.slug', 'visible'));
        $this->assertStringNotContainsString('"secret"', (string) $response->getContent());
    }

    // ──────────────────────────────────────────────
    // 4. Copy
    // ──────────────────────────────────────────────
    public function test_the_copy_payload_follows_the_contract(): void
    {
        // Arrange
        $page = $this->publishedPage(['url' => 'https://acme.test/pricing']);
        $section = $this->publishedSection($page, [
            'slug' => 'pricing-table',
            'layout_notes' => 'Three columns',
            'structured_data' => ['plans' => 3],
        ]);
        $section->styles()->attach(Style::factory()->create(['name' => 'Minimal']));
        $section->keywords()->attach(Keyword::factory()->create(['name' => 'toggle']));

        // Act - as Pro, since Copy prompt is Pro only (structured data included)
        $response = $this->actingAs(User::factory()->editor()->create())
            ->get($this->urlOf($page))->assertOk();

        // Assert
        $response->assertInertia(fn (Assert $inertia) => $inertia
            ->where('page.sections.0.copy.desktop.uigarage', 'section')
            ->where('page.sections.0.copy.desktop.version', 1)
            ->where('page.sections.0.copy.desktop.page.url', 'https://acme.test/pricing')
            ->where('page.sections.0.copy.desktop.section.layout_notes', 'Three columns')
            ->where('page.sections.0.copy.desktop.section.palette', ['#0a2540', '#ffffff'])
            ->where('page.sections.0.copy.desktop.section.styles', ['Minimal'])
            ->where('page.sections.0.copy.desktop.section.keywords', ['toggle'])
            ->where('page.sections.0.copy.desktop.section.structured_data', ['plans' => 3])
            ->where('page.sections.0.copy.desktop.source', url($this->urlOf($page)).'#pricing-table')
            ->where('page.sections.0.copy.desktop.image', ['device' => 'desktop', 'width' => 1440, 'height' => 800])
            ->etc());

        $payload = json_encode($response->viewData('page')['props']['page']['sections'][0]['copy']['desktop']);
        $this->assertStringNotContainsString('"id"', (string) $payload);
        $this->assertStringNotContainsString('.avif', (string) $payload);
    }

    public function test_free_viewers_get_structured_data_and_the_clean_image(): void
    {
        // Arrange - Copy prompt is free for everyone (spec 011)
        $page = $this->publishedPage();
        $this->publishedSection($page, ['structured_data' => ['layout' => 'zebra-grid-for-everyone']]);

        // Act + Assert - a visitor, then a free member
        foreach ([null, User::factory()->create()] as $viewer) {
            if ($viewer) {
                $this->actingAs($viewer);
            }

            $response = $this->get($this->urlOf($page))->assertOk();
            $response->assertInertia(fn (Assert $inertia) => $inertia
                ->where('page.sections.0.copy.desktop.section.structured_data.layout', 'zebra-grid-for-everyone')
                ->has('page.sections.0.copy_images.desktop'));
        }
    }

    public function test_a_section_without_styles_uses_the_website_styles(): void
    {
        // Arrange - style belongs to the website (spec 004)
        $page = $this->publishedPage();
        $page->website->styles()->attach(Style::factory()->create(['name' => 'Retro']));
        $this->publishedSection($page);

        // Act + Assert
        $this->get($this->urlOf($page))->assertInertia(fn (Assert $inertia) => $inertia
            ->where('page.sections.0.copy.desktop.website.styles', ['Retro'])
            ->where('page.sections.0.copy.desktop.section.styles', ['Retro']));
    }

    public function test_empty_copy_fields_are_present_as_null_or_empty_lists(): void
    {
        $page = $this->publishedPage();
        $this->publishedSection($page, ['palette' => null, 'layout_notes' => null]);

        $this->get($this->urlOf($page))->assertInertia(fn (Assert $inertia) => $inertia
            ->where('page.sections.0.copy.desktop.section.palette', [])
            ->where('page.sections.0.copy.desktop.section.styles', [])
            ->where('page.sections.0.copy.desktop.section.layout_notes', null)
            ->where('page.sections.0.copy.desktop.section.structured_data', null));
    }

    // ──────────────────────────────────────────────
    // 5. Privacy
    // ──────────────────────────────────────────────
    public function test_no_master_path_reaches_any_public_page(): void
    {
        // Arrange
        $page = $this->publishedPage();
        $this->publishedSection($page);
        Capture::factory()->for($page)->create(['master_path' => 'secret/master-path.png']);

        // Act + Assert
        foreach (['/', '/pages', "/sites/{$page->website->slug}", $this->urlOf($page)] as $url) {
            $content = (string) $this->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('master-path', $content, $url);
            $this->assertStringNotContainsString('captures/', $content, $url);
        }
    }

    // ──────────────────────────────────────────────
    // 6. Facets
    // ──────────────────────────────────────────────
    public function test_categories_are_grouped_under_their_titles(): void
    {
        // Arrange
        $website = Website::factory()->published()->create();
        $industry = Industry::factory()->create(['name' => 'Payments', 'slug' => 'payments']);
        $website->forceFill(['industry_id' => $industry->id])->save();
        $website->styles()->attach([
            Style::factory()->create(['name' => 'Modern', 'slug' => 'modern'])->id,
            Style::factory()->create(['name' => 'Tech', 'slug' => 'tech'])->id,
        ]);
        $page = $this->publishedPage(website: $website);
        $page->forceFill(['page_type_id' => PageType::factory()->create(['name' => 'Pricing', 'slug' => 'pricing'])->id])->save();

        // Act + Assert - no section has a hue, so "Colors" is left out
        $this->get($this->urlOf($page))->assertInertia(fn (Assert $inertia) => $inertia
            ->has('page.facets', 3)
            ->where('page.facets.0.label', 'Page type')
            ->where('page.facets.0.items.0.href', route('pages.type', ['pageType' => 'pricing']))
            ->where('page.facets.1.label', 'Industry')
            ->where('page.facets.1.items.0.label', 'Payments')
            ->where('page.facets.2.label', 'Style')
            ->where('page.facets.2.items.0.label', 'Modern')
            ->where('page.facets.1.items.0.href', route('industries.show', ['industry' => 'payments']))
            ->where('page.facets.2.items.1.href', route('styles.show', ['style' => 'tech'])));
    }

    // ──────────────────────────────────────────────
    // 7. Siblings
    // ──────────────────────────────────────────────
    public function test_it_links_the_previous_and_next_public_page(): void
    {
        // Arrange - a hidden page in the middle must be skipped. Prev/next
        // use the page name: a saved one, else website plus URL name.
        $website = Website::factory()->published()->create(['name' => 'Acme']);
        $first = $this->publishedPage(['title' => 'Acme Welcome'], $website);
        Page::factory()->inReview()->for($website)->create();
        $middle = $this->publishedPage(['title' => null], $website);
        $middle->forceFill(['path' => '/pricing', 'page_type_id' => PageType::factory()->create(['name' => 'Pricing'])->id])->save();
        $last = $this->publishedPage(['title' => 'Acme About'], $website);
        $this->publishedPage([], Website::factory()->published()->create());

        // Act + Assert
        $this->get($this->urlOf($middle))->assertInertia(fn (Assert $inertia) => $inertia
            ->where('page.siblings.previous.label', 'Acme Welcome')
            ->where('page.siblings.previous.url', url($this->urlOf($first)))
            ->where('page.siblings.next.label', 'Acme About')
            ->where('page.siblings.next.url', url($this->urlOf($last))));

        $this->get($this->urlOf($first))->assertInertia(fn (Assert $inertia) => $inertia
            ->where('page.siblings.previous', null)
            ->where('page.siblings.next.label', 'Acme Pricing'));
    }

    // ──────────────────────────────────────────────
    // 8. Page names
    // ──────────────────────────────────────────────
    public function test_the_heading_and_seo_title_use_the_page_name(): void
    {
        // Arrange - no name saved yet, so the default from the URL
        $website = Website::factory()->published()->create(['name' => 'GitHub']);
        $page = $this->publishedPage(['title' => null, 'original_title' => 'Pricing · Plans for every developer · GitHub', 'path' => '/features/copilot'], $website);

        // Act + Assert - the site's own title never shows
        $this->get($this->urlOf($page))->assertInertia(fn (Assert $inertia) => $inertia
            ->where('page.title', 'GitHub Copilot')
            ->where('page.path', '/features/copilot')
            ->where('seo.title', 'GitHub Copilot page design')
            ->where('seo.breadcrumbs.3.label', 'Copilot'));
    }

    // ──────────────────────────────────────────────
    // 9. Social
    // ──────────────────────────────────────────────
    public function test_the_social_card_uses_our_copy_of_the_og_image(): void
    {
        // Arrange
        $page = $this->publishedPage(['og_title' => 'Acme pricing', 'meta_description' => 'Plans.', 'og_image_url' => 'https://acme.test/og.png']);
        $page->forceFill(['og_image' => ['path' => "sites/{$page->website_id}/pages/{$page->id}/og.avif", 'width' => 1200, 'height' => 630, 'source_url' => 'https://acme.test/og.png']])->save();

        // Act + Assert - the site's own address never goes out
        $response = $this->get($this->urlOf($page));
        $response->assertInertia(fn (Assert $inertia) => $inertia
            ->where('page.social.title', 'Acme pricing')
            ->where('page.social.description', 'Plans.')
            ->where('page.social.image.width', 1200)
            ->where('page.social.domain', $page->website->domain));
        $this->assertStringNotContainsString('acme.test/og.png', (string) $response->getContent());
    }

    public function test_a_page_without_social_data_has_no_card(): void
    {
        $page = $this->publishedPage();

        $this->get($this->urlOf($page))->assertInertia(fn (Assert $inertia) => $inertia->where('page.social', null));
    }
}
