<?php

/**
 * AiSearchTest
 *
 * Spec 011, US5: /llms.txt, the Markdown twin of each public page, and
 * robots.txt naming the AI crawlers and keeping private paths out.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. llms.txt       - hubs above the thresholds, cached and cleared
 * 2. Markdown twin  - content, headers, head link, 404 rules
 * 3. robots.txt     - AI crawlers, private paths, llms line
 * ---------------------------------------------------------
 */

namespace Tests\Feature\PublicSite;

use App\Http\Controllers\PublicSite\SitemapController;
use App\Models\Industry;
use App\Models\Page;
use App\Models\PageType;
use App\Models\SectionType;
use App\Models\Style;
use App\Models\Website;
use App\Services\PublicSite\PublicUrlsChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesPublicPages;
use Tests\TestCase;

class AiSearchTest extends TestCase
{
    use CreatesPublicPages;
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. llms.txt
    // ──────────────────────────────────────────────
    public function test_llms_txt_lists_the_hubs_with_enough_pages(): void
    {
        config(['uigarage.public.index_threshold' => 2]);
        $fintech = Industry::factory()->create(['name' => 'Fintech', 'slug' => 'fintech']);
        $quiet = Industry::factory()->create(['name' => 'Quiet', 'slug' => 'quiet']);
        $pricing = PageType::factory()->create(['name' => 'Pricing', 'slug' => 'pricing']);
        $hero = SectionType::factory()->create(['name' => 'Hero', 'slug' => 'hero']);
        foreach (range(1, 3) as $i) {
            $page = $this->publishedPage(['page_type_id' => $pricing->id], Website::factory()->published()->create(['industry_id' => $fintech->id]));
            $this->publishedSection($page, ['section_type_id' => $hero->id]);
        }
        $this->publishedPage(website: Website::factory()->published()->create(['industry_id' => $quiet->id]));

        $response = $this->get('/llms.txt');

        $response->assertOk();
        $this->assertStringStartsWith('text/markdown', (string) $response->headers->get('Content-Type'));
        $text = (string) $response->getContent();
        $this->assertStringStartsWith("# UI Garage\n\n> A free library of real website designs: 4 pages from 4 live websites", $text);
        $this->assertStringContainsString('- [Pricing pages]('.route('pages.type', $pricing).'): 3 examples', $text);
        $this->assertStringContainsString('- [Fintech websites]('.route('industries.show', ['industry' => 'fintech']).'): 3 pages', $text);
        $this->assertStringContainsString('- [Hero examples]('.route('sections.show', ['sectionType' => 'hero']).'): 3 sections', $text);
        $this->assertStringNotContainsString('Quiet', $text);
    }

    public function test_llms_txt_is_cached_until_a_page_changes(): void
    {
        $page = $this->publishedPage();
        $this->get('/llms.txt');
        $this->assertNotNull(Cache::get('llms.txt'));

        app(PublicUrlsChanged::class)->forPage($page);

        $this->assertNull(Cache::get('llms.txt'));
    }

    // ──────────────────────────────────────────────
    // 2. Markdown twin
    // ──────────────────────────────────────────────
    public function test_a_public_page_has_a_markdown_twin(): void
    {
        $website = Website::factory()->published()->create(['name' => 'Stripe', 'domain' => 'stripe.com']);
        $website->styles()->attach(Style::factory()->create(['name' => 'Minimal']));
        $page = $this->publishedPage(website: $website);
        $type = SectionType::factory()->create(['name' => 'Pricing table']);
        $section = $this->publishedSection($page, ['section_type_id' => $type->id, 'title' => 'Plans', 'description' => 'Three plans side by side.']);
        $this->publishedSection($page, ['is_hidden' => true, 'title' => 'Hidden one']);
        $htmlUrl = route('sites.page', ['website' => $website->slug, 'page' => $page->slug]);

        $response = $this->get("/sites/{$website->slug}/{$page->slug}.md");

        $response->assertOk();
        $this->assertStringStartsWith('text/markdown', (string) $response->headers->get('Content-Type'));
        $this->assertSame("<{$htmlUrl}>; rel=\"canonical\"", $response->headers->get('Link'));
        $text = (string) $response->getContent();
        $this->assertStringContainsString('- **Website:** [Stripe]('.route('sites.show', $website).') (stripe.com)', $text);
        $this->assertStringContainsString('- **Styles:** Minimal', $text);
        $this->assertStringContainsString("- [Pricing table: Plans]({$htmlUrl}#{$section->slug}): Three plans side by side.", $text);
        $this->assertStringNotContainsString('Hidden one', $text);
        $this->assertStringContainsString("Source: UI Garage, {$htmlUrl}.", $text);
    }

    public function test_the_page_view_points_to_its_twin(): void
    {
        $page = $this->publishedPage();

        $this->get(route('sites.page', ['website' => $page->website->slug, 'page' => $page->slug]))
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('seo.markdown', route('sites.page.markdown', ['website' => $page->website->slug, 'page' => $page->slug])));
    }

    public function test_the_twin_is_a_404_for_a_page_that_is_not_public(): void
    {
        $website = Website::factory()->published()->create();
        $draft = Page::factory()->for($website)->create();
        $other = $this->publishedPage();

        $this->get("/sites/{$website->slug}/{$draft->slug}.md")->assertNotFound();
        // Scoped: another website's page is not found under this one.
        $this->get("/sites/{$website->slug}/{$other->slug}.md")->assertNotFound();
    }

    // ──────────────────────────────────────────────
    // 3. robots.txt
    // ──────────────────────────────────────────────
    public function test_robots_txt_names_ai_crawlers_and_keeps_private_paths_out(): void
    {
        $text = (string) $this->get('/robots.txt')->assertOk()->getContent();

        foreach (SitemapController::AI_CRAWLERS as $bot) {
            $this->assertStringContainsString("User-agent: {$bot}\n", $text);
        }
        foreach (['/admin', '/saved', '/settings', '/downloads'] as $path) {
            $this->assertStringContainsString("Disallow: {$path}\n", $text);
        }
        $this->assertStringContainsString("Allow: /\n", $text);
        $this->assertStringContainsString('# LLMs: '.route('llms'), $text);
    }
}
