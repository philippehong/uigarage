<?php

/**
 * StyleGuidePageTest
 *
 * The public style guide page and its Pro downloads (spec 006, US1,
 * contracts/public-routes.md): flag gate, missing guide, locked parts
 * never sent to non-Pro people, downloads per format.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. setUp()                 - a website with a built guide
 * 2. Flag, 404 and link tests
 * 3. Free vs Pro tests
 * 4. Download tests
 * 5. Exporter content tests
 * ---------------------------------------------------------
 */

namespace Tests\Feature\PublicSite;

use App\Features\StyleGuides;
use App\Models\User;
use App\Models\Website;
use App\Services\StyleGuides\SpecimenCutter;
use App\Services\StyleGuides\StyleGuideBuilder;
use App\Services\StyleGuides\StyleGuideExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Mockery\MockInterface;
use Tests\Concerns\CreatesStyleGuideFixtures;
use Tests\TestCase;

class StyleGuidePageTest extends TestCase
{
    use CreatesStyleGuideFixtures;
    use RefreshDatabase;

    private Website $website;

    // ──────────────────────────────────────────────
    // 1. setUp()
    // ──────────────────────────────────────────────
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('public');
        $this->mock(SpecimenCutter::class, function (MockInterface $mock) {
            $mock->shouldReceive('cut')->andReturn([]);
            $mock->shouldReceive('clear');
        });

        $this->website = $this->websiteWithGuideData();
        app(StyleGuideBuilder::class)->build($this->website);
    }

    private function url(string $suffix = ''): string
    {
        return "/sites/{$this->website->slug}/style-guide{$suffix}";
    }

    // The launch state: the flag on for visitors and members too.
    private function openToEveryone(User ...$users): void
    {
        Feature::for([null, ...$users])->activate(StyleGuides::class);
    }

    // ──────────────────────────────────────────────
    // 2. Flag, 404 and link tests
    // ──────────────────────────────────────────────
    public function test_it_is_a_404_while_the_flag_is_off(): void
    {
        $this->get($this->url())->assertNotFound();
        $this->actingAs(User::factory()->create())->get($this->url())->assertNotFound();
        $this->actingAs(User::factory()->create())->get($this->url('/css'))->assertNotFound();
    }

    public function test_every_style_guide_route_carries_the_flag(): void
    {
        foreach (Route::getRoutes() as $route) {
            // The admin tab is staff tooling behind the panel's own access
            // rules (editors and admins), not part of the public release.
            if (str_contains($route->uri(), 'style-guide') && ! str_starts_with($route->uri(), 'admin/')) {
                $this->assertContains('flag:style-guides', $route->gatherMiddleware(), "Unflagged: {$route->uri()}");
            }
        }
    }

    public function test_a_website_without_a_guide_is_a_404(): void
    {
        $other = $this->publishedPage()->website;

        $this->actingAs(User::factory()->admin()->create())
            ->get("/sites/{$other->slug}/style-guide")
            ->assertNotFound();
    }

    public function test_site_and_page_views_link_the_guide_only_with_the_flag(): void
    {
        $page = $this->website->pages()->first();

        $this->get("/sites/{$this->website->slug}")->assertInertia(fn (Assert $view) => $view->where('style_guide_href', null));

        $this->actingAs(User::factory()->admin()->create());
        $this->get("/sites/{$this->website->slug}")->assertInertia(fn (Assert $view) => $view
            ->where('style_guide_href', route('sites.style-guide', ['website' => $this->website->slug])));
        $this->get("/sites/{$this->website->slug}/{$page->slug}")->assertInertia(fn (Assert $view) => $view
            ->where('style_guide_href', route('sites.style-guide', ['website' => $this->website->slug])));
    }

    public function test_the_page_view_gets_a_style_guide_teaser_with_design_md_for_pro_only(): void
    {
        $page = $this->website->pages()->first();
        $pageUrl = "/sites/{$this->website->slug}/{$page->slug}";

        // Flag off: no teaser, like the link.
        $this->get($pageUrl)->assertInertia(fn (Assert $view) => $view->where('style_guide', null));

        // A free member sees swatches and fonts, but no DESIGN.md link.
        $member = User::factory()->create();
        $this->openToEveryone($member);
        $this->actingAs($member)->get($pageUrl)->assertInertia(fn (Assert $view) => $view
            ->where('style_guide.href', route('sites.style-guide', ['website' => $this->website->slug]))
            ->where('style_guide.design_md', null)
            ->has('style_guide.colors')
            ->where('style_guide.colors', fn ($colors) => count($colors) >= 1 && count($colors) <= 5)
            ->where('style_guide.fonts', fn ($fonts) => count($fonts) <= 2)
        );

        // Staff count as Pro and get the DESIGN.md download to copy.
        $this->actingAs(User::factory()->admin()->create())->get($pageUrl)->assertInertia(fn (Assert $view) => $view
            ->where('style_guide.design_md', route('sites.style-guide.download', ['website' => $this->website->slug, 'format' => 'design-md'])));
    }

    // ──────────────────────────────────────────────
    // 3. Free vs Pro tests
    // ──────────────────────────────────────────────
    public function test_a_visitor_gets_free_parts_and_no_locked_values(): void
    {
        $this->openToEveryone();

        $response = $this->get($this->url())->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('sites/style-guide')
            ->where('is_pro', false)
            ->where('locked', ['type_scale', 'spacing', 'radius', 'shadows', 'buttons'])
            ->where('guide.type_scale', null)
            ->where('guide.buttons', null)
            ->where('guide.colors.brand.0.hex', '#635BFF')
            ->where('guide.colors.brand.0.href', route('pages.index', ['color' => 'blue']))
            ->where('downloads', []));

        // The Pro values are not anywhere in the page, not even hidden.
        $this->assertStringNotContainsString('Financial infrastructure', (string) $response->getContent());
    }

    public function test_pro_gets_every_part_and_the_downloads(): void
    {
        $this->actingAs(User::factory()->editor()->create())
            ->get($this->url())
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('is_pro', true)
                ->where('locked', [])
                ->where('guide.type_scale.0.role', 'h1')
                ->where('guide.spacing.base', 8)
                ->has('downloads', 4));
    }

    // ──────────────────────────────────────────────
    // 4. Download tests
    // ──────────────────────────────────────────────
    public function test_downloads_are_pro_only(): void
    {
        $member = User::factory()->create();
        $this->openToEveryone($member);

        $this->get($this->url('/css'))->assertForbidden();
        $this->actingAs($member)->get($this->url('/css'))->assertForbidden();
    }

    public function test_pro_downloads_each_format(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $slug = $this->website->slug;

        $this->get($this->url('/design-md'))->assertOk()
            ->assertHeader('Content-Disposition', "attachment; filename=\"{$slug}-DESIGN.md\"")
            ->assertSee('## Typography', false);
        $this->get($this->url('/tailwind'))->assertOk()->assertSee('@theme {', false)->assertSee('--color-brand: #635BFF;', false);
        $this->get($this->url('/css'))->assertOk()->assertSee(':root {', false);
        $json = $this->get($this->url('/json'))->assertOk()->assertHeader('Content-Type', 'application/json')->json();
        $this->assertSame(['$value' => '#635BFF', '$type' => 'color'], $json['color']['color-brand']);
        $this->get($this->url('/pdf'))->assertNotFound();
    }

    // ──────────────────────────────────────────────
    // 5. Exporter content tests
    // ──────────────────────────────────────────────
    public function test_exports_use_the_same_token_names(): void
    {
        $guide = $this->website->styleGuide()->first()->data;
        $exporter = app(StyleGuideExporter::class);
        $names = array_column($exporter->tokens($guide), 'name');

        $this->assertContains('font-heading', $names);
        $this->assertContains('text-h1', $names);
        $this->assertContains('text-h1--line-height', $names);
        $this->assertContains('radius-pill', $names);
        $this->assertContains('shadow-1', $names);
        $tailwind = $exporter->tailwind($guide);
        foreach ($names as $name) {
            $this->assertStringContainsString("--{$name}:", $tailwind);
            $this->assertStringContainsString("--{$name}:", $exporter->css($guide));
        }
        $this->assertStringContainsString('--text-h1: 3.5rem;', $tailwind);
        $this->assertStringContainsString('--font-heading: "Inter", ui-sans-serif, system-ui, sans-serif;', $tailwind);
    }
}
