<?php

/**
 * CleanDownloadTest
 *
 * Clean HD downloads for Pro (spec 009, US5, FR-025): no footer, full
 * resolution, never sent to a free page, and the same clean file behind
 * MCP image links (FR-020).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. setUp() and helpers - fake script, a public page with a master
 * 2. Who may download    - visitor, free member, Pro
 * 3. Section             - full width, no footer, made once, recut = new file
 * 4. Full page           - the master PNG as a named file
 * 5. Public only         - hidden section, page in review
 * 6. Page props          - clean links only for Pro
 * 7. MCP                 - signed links serve the clean file
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Downloads;

use App\Enums\Device;
use App\Models\Capture;
use App\Models\Page;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesPublicPages;
use Tests\TestCase;

class CleanDownloadTest extends TestCase
{
    use CreatesPublicPages;
    use RefreshDatabase;

    private Page $page;

    private Section $hero;

    /** @var list<array<string, mixed>> image script inputs seen by the fake */
    private array $inputs = [];

    // ──────────────────────────────────────────────
    // 1. setUp() and helpers
    // ──────────────────────────────────────────────
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('masters');
        Storage::fake('public');

        // Fake image script: "writes" every output and records its input.
        Process::fake(function (PendingProcess $process) {
            $input = json_decode((string) $process->input, true);
            $this->inputs[] = $input;
            foreach ($input['crops'] as $crop) {
                foreach ($crop['outputs'] as $output) {
                    file_put_contents($output['path'], 'clean-avif');
                }
            }

            return Process::result(output: '{"outputs":[]}');
        });

        $this->page = $this->publishedPage(['slug' => 'pricing']);
        $this->page->website->forceFill(['name' => 'Stripe'])->save();
        $masterPath = "sites/{$this->page->website_id}/pages/{$this->page->id}/captures/desktop/master.png";
        Storage::disk('masters')->put($masterPath, 'master-png');
        Capture::factory()->for($this->page)->create(['master_path' => $masterPath, 'width' => 2880, 'density' => 2]);
        $this->hero = $this->publishedSection($this->page, ['slug' => 'hero']);
    }

    private function pro(): User
    {
        return User::factory()->editor()->create();
    }

    private function sectionUrl(?Section $section = null): string
    {
        return route('downloads.section', ['section' => ($section ?? $this->hero)->id, 'device' => 'desktop']);
    }

    private function pageUrl(): string
    {
        return route('downloads.page', ['page' => $this->page->id, 'device' => 'desktop']);
    }

    // ──────────────────────────────────────────────
    // 2. Who may download
    // ──────────────────────────────────────────────
    // Free for everyone since spec 011 (Philippe, 2026-12-12).
    public function test_visitors_and_free_members_can_download(): void
    {
        $this->get($this->sectionUrl())->assertOk();
        $this->get($this->pageUrl())->assertOk();

        $member = User::factory()->create();
        $this->actingAs($member)->get($this->sectionUrl())->assertOk();
        $this->actingAs($member)->get($this->pageUrl())->assertOk();
    }

    public function test_downloads_are_throttled_per_ip(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->get($this->pageUrl())->assertOk();
        }

        $this->get($this->pageUrl())->assertTooManyRequests();
    }

    public function test_the_copy_prompt_image_has_no_footer(): void
    {
        $url = route('downloads.section-clean', ['section' => $this->hero->id, 'device' => 'desktop']);

        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/avif');
        $this->assertSame('none', $this->inputs[0]['crops'][0]['outputs'][0]['mark']);
    }

    public function test_a_paying_member_can_download(): void
    {
        $member = User::factory()->create(['stripe_id' => 'cus_clean']);
        $member->subscriptions()->create(['type' => 'pro', 'stripe_id' => 'sub_clean', 'stripe_status' => 'active']);

        $this->actingAs($member)->get($this->sectionUrl())->assertOk();
    }

    // ──────────────────────────────────────────────
    // 3. Section
    // ──────────────────────────────────────────────
    public function test_the_section_download_is_cut_at_full_width_with_the_credit_and_made_once(): void
    {
        $pro = $this->pro();

        $response = $this->actingAs($pro)->get($this->sectionUrl());
        $response->assertOk()->assertHeader('Content-Type', 'image/avif');
        $this->assertSame('clean-avif', $response->streamedContent());

        $output = $this->inputs[0]['crops'][0]['outputs'][0];
        $this->assertSame('footer', $output['mark']);
        $this->assertSame(2880, $output['width']);
        $this->assertSame($this->hero->box(Device::Desktop), $this->inputs[0]['crops'][0]['box']);

        // The second request streams the stored file.
        $this->actingAs($pro)->get($this->sectionUrl())->assertOk();
        $this->assertCount(1, $this->inputs);

        // Nothing clean lands on the public disk.
        $this->assertSame([], Storage::disk('public')->allFiles('clean'));
    }

    public function test_a_recut_section_gets_a_new_file(): void
    {
        $pro = $this->pro();
        $this->actingAs($pro)->get($this->sectionUrl())->assertOk();

        $this->hero->forceFill(['boxes' => ['desktop' => ['x' => 0, 'y' => 100, 'width' => 1440, 'height' => 500]]])->save();
        $this->actingAs($pro)->get($this->sectionUrl())->assertOk();

        $this->assertCount(2, $this->inputs);
        $this->assertSame(100, $this->inputs[1]['crops'][0]['box']['y']);
    }

    public function test_a_device_that_was_not_captured_is_404(): void
    {
        $this->actingAs($this->pro())
            ->get(route('downloads.section', ['section' => $this->hero->id, 'device' => 'mobile']))
            ->assertNotFound();
        $this->actingAs($this->pro())
            ->get(route('downloads.section', ['section' => $this->hero->id, 'device' => 'watch']))
            ->assertNotFound();
    }

    // ──────────────────────────────────────────────
    // 4. Full page
    // ──────────────────────────────────────────────
    public function test_the_full_page_is_the_master_png_as_a_named_file(): void
    {
        $response = $this->actingAs($this->pro())->get($this->pageUrl());

        $response->assertOk()->assertDownload('stripe-pricing-desktop.png');
        $this->assertSame('master-png', $response->streamedContent());
    }

    // ──────────────────────────────────────────────
    // 5. Public only
    // ──────────────────────────────────────────────
    public function test_hidden_sections_and_pages_in_review_are_404(): void
    {
        $hidden = $this->publishedSection($this->page, ['slug' => 'secret', 'is_hidden' => true]);
        $this->actingAs($this->pro())->get($this->sectionUrl($hidden))->assertNotFound();

        $this->page->forceFill(['published_at' => null])->save();
        $this->actingAs($this->pro())->get($this->sectionUrl())->assertNotFound();
        $this->actingAs($this->pro())->get($this->pageUrl())->assertNotFound();
    }

    // ──────────────────────────────────────────────
    // 6. Page props
    // ──────────────────────────────────────────────
    public function test_pro_page_props_carry_the_clean_links(): void
    {
        $this->actingAs($this->pro())
            ->get("/sites/{$this->page->website->slug}/pricing")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('page.sections.0.downloads.desktop', "/downloads/sections/{$this->hero->id}/desktop")
                ->where('page.devices.0.download', "/downloads/pages/{$this->page->id}/desktop"));
    }

    public function test_free_pages_carry_download_and_copy_image_links(): void
    {
        foreach ([null, User::factory()->create()] as $viewer) {
            $request = $viewer ? $this->actingAs($viewer) : $this;
            $request->get("/sites/{$this->page->website->slug}/pricing")
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->where('page.sections.0.downloads.desktop', "/downloads/sections/{$this->hero->id}/desktop")
                    ->where('page.sections.0.copy_images.desktop', "/downloads/sections/{$this->hero->id}/desktop/clean")
                    ->where('page.devices.0.download', "/downloads/pages/{$this->page->id}/desktop"));
        }
    }

    // ──────────────────────────────────────────────
    // 7. MCP
    // ──────────────────────────────────────────────
    public function test_mcp_image_links_serve_the_clean_file(): void
    {
        $link = URL::temporarySignedRoute('mcp.images.section', now()->addDay(), ['section' => $this->hero->id, 'device' => 'desktop']);

        $response = $this->get($link);

        $response->assertOk();
        $this->assertSame('clean-avif', $response->streamedContent());
        $this->assertSame('none', $this->inputs[0]['crops'][0]['outputs'][0]['mark']);
    }
}
