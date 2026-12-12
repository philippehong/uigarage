<?php

/**
 * McpToolsTest
 *
 * The four MCP tools (spec 009, US4, FR-018 to FR-020): Pro only, public
 * data only, and signed image links that expire.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. setUp() and helpers - preview flags on, a public page with sections
 * 2. Pro gate            - free members get the pricing sentence
 * 3. search_pages        - words and categories, public pages only
 * 4. get_page            - sections with tokens, hidden ones left out
 * 5. get_section         - structured data, device checks, not found
 * 6. get_style_guide     - formats, no guide yet
 * 7. Image links         - signed, served, expired, tampered, hidden
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\UiGarageServer;
use App\Mcp\Tools\GetPageTool;
use App\Mcp\Tools\GetSectionTool;
use App\Mcp\Tools\GetStyleGuideTool;
use App\Mcp\Tools\SearchPagesTool;
use App\Models\Capture;
use App\Models\Page;
use App\Models\Section;
use App\Models\User;
use App\Models\Website;
use App\Services\StyleGuides\SpecimenCutter;
use App\Services\StyleGuides\StyleGuideBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Pennant\Feature;
use Mockery\MockInterface;
use Tests\Concerns\CreatesPublicPages;
use Tests\Concerns\CreatesStyleGuideFixtures;
use Tests\TestCase;

class McpToolsTest extends TestCase
{
    use CreatesPublicPages;
    use CreatesStyleGuideFixtures;
    use RefreshDatabase;

    private Page $page;

    private Section $hero;

    // ──────────────────────────────────────────────
    // 1. setUp() and helpers
    // ──────────────────────────────────────────────
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['uigarage.preview_flags' => true]);
        Feature::flushCache();

        $website = Website::factory()->published()->create(['name' => 'Stripe', 'slug' => 'stripe', 'domain' => 'stripe.com']);
        $this->page = $this->publishedPage(['slug' => 'pricing', 'title' => 'Stripe pricing'], $website);
        $this->hero = $this->publishedSection($this->page, [
            'slug' => 'hero',
            'position' => 1,
            'title' => 'Simple pricing',
            'structured_data' => ['layout' => ['tag' => 'section'], 'tokens' => ['colors' => ['#0a2540']], 'text' => 'Simple pricing for every business'],
        ]);
    }

    // A master on the private disk and a fake image script, so the signed
    // link can make the clean file (spec 009, US5).
    private function withCleanSource(): void
    {
        Storage::fake('masters');
        Storage::disk('masters')->put('masters/pricing-desktop.png', 'png');
        Capture::factory()->for($this->page)->create(['master_path' => 'masters/pricing-desktop.png']);
        Process::fake(function (PendingProcess $process) {
            foreach (json_decode((string) $process->input, true)['crops'] as $crop) {
                file_put_contents($crop['outputs'][0]['path'], 'avif-bytes');
            }

            return Process::result(output: '{"outputs":[]}');
        });
    }

    private function proMember(): User
    {
        return User::factory()->editor()->create();
    }

    // ──────────────────────────────────────────────
    // 2. Pro gate
    // ──────────────────────────────────────────────
    public function test_free_members_get_the_pricing_sentence_from_every_tool(): void
    {
        $member = User::factory()->create();

        foreach ([SearchPagesTool::class, GetPageTool::class, GetSectionTool::class, GetStyleGuideTool::class] as $tool) {
            UiGarageServer::actingAs($member)->tool($tool, ['site' => 'stripe', 'page' => 'pricing', 'section' => 'hero'])
                ->assertSee('MCP needs UI Garage Pro')
                ->assertSee('$39 a year')
                ->assertDontSee('Simple pricing');
        }
    }

    public function test_a_paying_member_gets_answers(): void
    {
        $member = User::factory()->create(['stripe_id' => 'cus_mcp']);
        $member->subscriptions()->create(['type' => 'pro', 'stripe_id' => 'sub_mcp', 'stripe_status' => 'active']);

        UiGarageServer::actingAs($member)->tool(SearchPagesTool::class, [])
            ->assertOk()
            ->assertSee('pricing');
    }

    // ──────────────────────────────────────────────
    // 3. search_pages
    // ──────────────────────────────────────────────
    public function test_search_finds_public_pages_by_words_and_skips_review(): void
    {
        $inReview = Page::factory()->inReview()->for(Website::factory()->published()->create(['name' => 'Hidden Co']))->create(['slug' => 'secret']);
        $this->publishedSection($this->publishedPage(['slug' => 'other']), ['title' => 'Team photos']);

        UiGarageServer::actingAs($this->proMember())->tool(SearchPagesTool::class, ['query' => 'simple pricing'])
            ->assertOk()
            ->assertSee(['"site":"stripe"', '"page":"pricing"', '"count":1'])
            ->assertDontSee([$inReview->slug, 'Team photos']);
    }

    public function test_search_with_no_match_says_so(): void
    {
        UiGarageServer::actingAs($this->proMember())->tool(SearchPagesTool::class, ['query' => 'zzzzqqq'])
            ->assertSee('No pages match');
    }

    public function test_search_limit_is_validated(): void
    {
        UiGarageServer::actingAs($this->proMember())->tool(SearchPagesTool::class, ['limit' => 50])
            ->assertHasErrors();
    }

    // ──────────────────────────────────────────────
    // 4. get_page
    // ──────────────────────────────────────────────
    public function test_get_page_lists_visible_sections_with_tokens_and_no_layout(): void
    {
        $this->publishedSection($this->page, ['slug' => 'secret-block', 'is_hidden' => true]);

        UiGarageServer::actingAs($this->proMember())->tool(GetPageTool::class, ['site' => 'stripe', 'page' => 'pricing'])
            ->assertOk()
            ->assertSee(['"slug":"hero"', 'Simple pricing for every business', '#0a2540'])
            ->assertDontSee(['secret-block', '"layout"']);
    }

    public function test_get_page_answers_not_found_for_unknown_or_unpublished(): void
    {
        $draft = Page::factory()->inReview()->for($this->page->website)->create(['slug' => 'draft']);

        UiGarageServer::actingAs($this->proMember())->tool(GetPageTool::class, ['site' => 'stripe', 'page' => $draft->slug])
            ->assertHasErrors(['Not found: stripe/draft']);
        UiGarageServer::actingAs($this->proMember())->tool(GetPageTool::class, ['site' => 'nope', 'page' => 'pricing'])
            ->assertHasErrors(['Not found']);
    }

    // ──────────────────────────────────────────────
    // 5. get_section
    // ──────────────────────────────────────────────
    public function test_get_section_returns_the_layout_tree_and_checks_the_device(): void
    {
        UiGarageServer::actingAs($this->proMember())->tool(GetSectionTool::class, ['site' => 'stripe', 'page' => 'pricing', 'section' => 'hero'])
            ->assertOk()
            ->assertSee(['"layout"', '"device":"desktop"', 'mcp/images/sections']);

        UiGarageServer::actingAs($this->proMember())->tool(GetSectionTool::class, ['site' => 'stripe', 'page' => 'pricing', 'section' => 'hero', 'device' => 'mobile'])
            ->assertHasErrors(['not captured on mobile']);

        UiGarageServer::actingAs($this->proMember())->tool(GetSectionTool::class, ['site' => 'stripe', 'page' => 'pricing', 'section' => 'missing'])
            ->assertHasErrors(['Not found']);
    }

    // ──────────────────────────────────────────────
    // 6. get_style_guide
    // ──────────────────────────────────────────────
    public function test_get_style_guide_exports_each_format(): void
    {
        $this->mock(SpecimenCutter::class, function (MockInterface $mock) {
            $mock->shouldReceive('cut')->andReturn([]);
            $mock->shouldReceive('clear');
        });
        $website = $this->websiteWithGuideData();
        app(StyleGuideBuilder::class)->build($website);

        UiGarageServer::actingAs($this->proMember())->tool(GetStyleGuideTool::class, ['site' => $website->slug])
            ->assertOk()
            ->assertSee('#');
        UiGarageServer::actingAs($this->proMember())->tool(GetStyleGuideTool::class, ['site' => $website->slug, 'format' => 'tailwind'])
            ->assertSee('@theme');
        UiGarageServer::actingAs($this->proMember())->tool(GetStyleGuideTool::class, ['site' => $website->slug, 'format' => 'pdf'])
            ->assertHasErrors();
    }

    public function test_get_style_guide_without_a_guide_says_so(): void
    {
        UiGarageServer::actingAs($this->proMember())->tool(GetStyleGuideTool::class, ['site' => 'stripe'])
            ->assertSee('No style guide yet for Stripe');
    }

    // ──────────────────────────────────────────────
    // 7. Image links
    // ──────────────────────────────────────────────
    public function test_signed_image_links_serve_until_they_expire(): void
    {
        $this->withCleanSource();
        $link = URL::temporarySignedRoute('mcp.images.section', now()->addDay(), ['section' => $this->hero->id, 'device' => 'desktop']);

        $this->get($link)->assertOk();
        $this->get($link.'x')->assertForbidden();
        $this->get(route('mcp.images.section', ['section' => $this->hero->id, 'device' => 'desktop']))->assertForbidden();

        $this->travel(25)->hours();
        $this->get($link)->assertForbidden();
    }

    public function test_hidden_sections_are_not_served_even_with_a_valid_link(): void
    {
        $this->withCleanSource();
        $link = URL::temporarySignedRoute('mcp.images.section', now()->addDay(), ['section' => $this->hero->id, 'device' => 'desktop']);

        $this->hero->forceFill(['is_hidden' => true])->save();

        $this->get($link)->assertNotFound();
    }
}
