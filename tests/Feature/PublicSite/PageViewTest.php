<?php

/**
 * PageViewTest
 *
 * The page view at /sites/{website}/{page} (spec 002, US2 and US3):
 * visibility, the props shape, hidden sections, the Copy to AI payload
 * and that no master path ever reaches a public response.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Visibility - 404 for in review, rejected, other website, unpublished website
 * 2. Props      - tiles, sections in order, boxes, images, tags
 * 3. Hidden     - hidden sections are not outlined, listed or copyable
 * 4. Copy       - payload contract, version 1, no paths or ids
 * 5. Privacy    - no master path in any public page
 * 6. Spec 004   - labeled tag groups, prev/next, website styles in Copy to AI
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

        // Act
        $response = $this->get($this->urlOf($page))->assertOk();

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
        $this->assertStringNotContainsString('.webp', (string) $payload);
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
    // 6. Spec 004
    // ──────────────────────────────────────────────
    public function test_tags_come_in_labeled_groups(): void
    {
        // Arrange - a website with an industry and two styles
        $industry = Industry::factory()->create(['name' => 'Fintech']);
        $website = Website::factory()->published()->create(['industry_id' => $industry->id]);
        $website->styles()->attach([
            Style::factory()->create(['name' => 'Retro'])->id,
            Style::factory()->create(['name' => 'Modern'])->id,
        ]);
        $page = $this->publishedPage(['page_type_id' => PageType::factory()->create(['name' => 'Pricing'])->id], $website);

        // Act + Assert
        $this->get($this->urlOf($page))->assertInertia(fn (Assert $inertia) => $inertia
            ->where('page.tagGroups.0.label', 'Page type')
            ->where('page.tagGroups.0.tags.0.label', 'Pricing')
            ->where('page.tagGroups.1.label', 'Industry')
            ->where('page.tagGroups.1.tags.0.label', 'Fintech')
            ->where('page.tagGroups.2.label', 'Style')
            ->where('page.tagGroups.2.tags.0.label', 'Modern')
            ->where('page.tagGroups.2.tags.1.label', 'Retro')
            ->missing('page.tags')
            ->etc());
    }

    public function test_previous_and_next_follow_the_page_type_order(): void
    {
        // Arrange - home (position 1), pricing (2), about (3), one hidden in review
        $website = Website::factory()->published()->create();
        $types = collect(['Home' => 1, 'Pricing' => 2, 'About' => 3])
            ->map(fn (int $position, string $name) => PageType::factory()->create(['name' => $name, 'position' => $position]));
        $about = $this->publishedPage(['page_type_id' => $types['About']->id, 'path' => '/about'], $website);
        $home = $this->publishedPage(['page_type_id' => $types['Home']->id, 'path' => '/'], $website);
        $pricing = $this->publishedPage(['page_type_id' => $types['Pricing']->id, 'path' => '/pricing'], $website);
        Page::factory()->inReview()->for($website)->create(['page_type_id' => $types['Home']->id]);

        // Act + Assert
        $this->get($this->urlOf($home))->assertInertia(fn (Assert $inertia) => $inertia
            ->where('page.previous', null)
            ->where('page.next.title', 'Pricing')
            ->where('page.next.url', url($this->urlOf($pricing)))
            ->etc());
        $this->get($this->urlOf($pricing))->assertInertia(fn (Assert $inertia) => $inertia
            ->where('page.previous.title', 'Home')
            ->where('page.next.title', 'About')
            ->etc());
        $this->get($this->urlOf($about))->assertInertia(fn (Assert $inertia) => $inertia
            ->where('page.next', null)
            ->etc());
    }

    public function test_copy_to_ai_merges_section_and_website_styles(): void
    {
        $page = $this->publishedPage();
        $page->website->styles()->attach(Style::factory()->create(['name' => 'Tech']));
        $section = $this->publishedSection($page);
        $section->styles()->attach(Style::factory()->create(['name' => 'Minimal']));

        $this->get($this->urlOf($page))->assertInertia(fn (Assert $inertia) => $inertia
            ->where('page.sections.0.copy.desktop.section.styles', ['Minimal', 'Tech'])
            ->etc());
    }
}
