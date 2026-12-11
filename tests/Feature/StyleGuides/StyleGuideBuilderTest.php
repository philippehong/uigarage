<?php

/**
 * StyleGuideBuilderTest
 *
 * Building a website's style guide (spec 006, US1) from its published
 * pages: what is read, what is left out, the JSON shape, specimens with
 * the real image script, the job and the rebuild command.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. JSON shape and content
 * 2. What is left out (hidden sections, unpublished pages, file hosts)
 * 3. Removal when nothing is published
 * 4. Specimens (master box maths, real script)
 * 5. Job dispatch and rebuild command
 * ---------------------------------------------------------
 */

namespace Tests\Feature\StyleGuides;

use App\Enums\Device;
use App\Jobs\BuildStyleGuideJob;
use App\Models\Capture;
use App\Models\Font;
use App\Models\Page;
use App\Models\Section;
use App\Models\WebsiteStyleGuide;
use App\Services\Review\PageReviewService;
use App\Services\StyleGuides\SpecimenCutter;
use App\Services\StyleGuides\StyleGuideBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\Concerns\CreatesStyleGuideFixtures;
use Tests\TestCase;

class StyleGuideBuilderTest extends TestCase
{
    use CreatesStyleGuideFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('masters');
        Storage::fake('public');
    }

    private function fakeSpecimens(): void
    {
        $this->mock(SpecimenCutter::class, function (MockInterface $mock) {
            $mock->shouldReceive('cut')->andReturn(['h1' => 'sites/1/style-guide/h1.avif']);
            $mock->shouldReceive('clear');
        });
    }

    // ──────────────────────────────────────────────
    // 1. JSON shape and content
    // ──────────────────────────────────────────────
    public function test_it_builds_version_1_from_published_pages(): void
    {
        $this->fakeSpecimens();
        $website = $this->websiteWithGuideData();
        Font::findOrMake('Inter', 'google')->pages()->attach($website->pages()->first(), [
            'role' => 'heading', 'weights' => json_encode([400, 600]), 'uses' => 12, 'file_host' => 'fonts.gstatic.com', 'is_uncertain' => false,
        ]);

        $guide = app(StyleGuideBuilder::class)->build($website);

        $this->assertInstanceOf(WebsiteStyleGuide::class, $guide);
        $data = $guide->data;
        $this->assertSame(1, $data['version']);
        $this->assertSame(['pages' => 1, 'sections' => 2, 'styled_pages' => 1, 'styled_sections' => 2], $data['built_from']);
        $this->assertSame(['name' => 'Inter', 'slug' => 'inter', 'source' => 'google', 'source_url' => 'https://fonts.google.com/specimen/Inter', 'roles' => ['heading'], 'weights' => [400, 600]], $data['fonts'][0]);
        $this->assertSame('h1', $data['type_scale'][0]['role']);
        $this->assertStringContainsString('style-guide/h1.avif?v=', (string) $data['type_scale'][0]['specimen']);
        $this->assertArrayNotHasKey('specimen_from', $data['type_scale'][0]);
        $this->assertSame('#635BFF', $data['colors']['brand'][0]['hex']);
        $this->assertSame(8, $data['spacing']['base']);
        $this->assertSame('filled', $data['buttons'][0]['variant']);
        $this->assertStringStartsWith("{$website->name} uses Inter", $data['summary']);
        $this->assertSame(1, $guide->page_count);
    }

    // ──────────────────────────────────────────────
    // 2. What is left out
    // ──────────────────────────────────────────────
    public function test_hidden_sections_and_unpublished_pages_are_ignored_and_no_paths_leak(): void
    {
        $this->fakeSpecimens();
        $website = $this->websiteWithGuideData();
        $hiddenTree = $this->heroTree();
        $hiddenTree['children'][1]['style']['font'] = 'Comic Sans MS';
        $this->styledSection($website->pages()->first(), $hiddenTree, 1200, ['position' => 3, 'is_hidden' => true]);
        $draft = Page::factory()->inReview()->for($website)->create();
        Section::factory()->for($draft)->create(['structured_data' => ['layout' => ['tree' => $hiddenTree]]]);

        $data = app(StyleGuideBuilder::class)->build($website)?->data;
        $json = (string) json_encode($data);

        $this->assertSame(2, $data['built_from']['sections']);
        $this->assertStringNotContainsString('Comic Sans', $json);
        $this->assertStringNotContainsString('file_host', $json);
        $this->assertStringNotContainsString('fonts.gstatic.com', $json);
        $this->assertStringNotContainsString('"sites\/', $json);
    }

    // Pages captured before the station read styles have no layout tree.
    public function test_pages_without_style_data_are_counted_apart(): void
    {
        $this->fakeSpecimens();
        $website = $this->websiteWithGuideData();
        $old = $this->publishedPage([], $website);
        $this->publishedSection($old, ['structured_data' => ['copy' => [], 'counts' => []]]);

        $built = app(StyleGuideBuilder::class)->build($website)?->data['built_from'];

        $this->assertSame(['pages' => 2, 'sections' => 3, 'styled_pages' => 1, 'styled_sections' => 2], $built);
    }

    // ──────────────────────────────────────────────
    // 3. Removal when nothing is published
    // ──────────────────────────────────────────────
    public function test_the_guide_is_removed_when_no_page_is_published(): void
    {
        $this->fakeSpecimens();
        $website = $this->websiteWithGuideData();
        app(StyleGuideBuilder::class)->build($website);
        $this->assertNotNull($website->styleGuide()->first());

        app(PageReviewService::class)->unpublish($website->pages()->first());

        $this->assertNull($website->styleGuide()->first());
    }

    // ──────────────────────────────────────────────
    // 4. Specimens
    // ──────────────────────────────────────────────
    public function test_master_box_uses_the_origin_or_a_centred_fallback(): void
    {
        $capture = new Capture(['css_width' => 1440, 'density' => 2]);
        $section = new Section(['boxes' => ['desktop' => ['x' => 0, 'y' => 700, 'width' => 1440, 'height' => 500]]]);
        $section->structured_data = ['layout' => ['size' => ['width' => 1200, 'height' => 500]]];
        $cutter = app(SpecimenCutter::class);

        // No origin: element centred, (1440 - 1200) / 2 = 120.
        $this->assertSame(['x' => 208, 'y' => 788, 'width' => 324, 'height' => 64], $cutter->masterBox($section, $capture, ['x' => 100, 'y' => 100, 'w' => 300, 'h' => 40]));

        $section->structured_data = ['layout' => ['origin' => ['x' => 40, 'y' => 710]]];
        $this->assertSame(['x' => 128, 'y' => 798, 'width' => 324, 'height' => 64], $cutter->masterBox($section, $capture, ['x' => 100, 'y' => 100, 'w' => 300, 'h' => 40]));

        // Never outside the section.
        $this->assertSame(1200, $cutter->masterBox($section, $capture, ['x' => 0, 'y' => 480, 'w' => 300, 'h' => 100])['y'] + $cutter->masterBox($section, $capture, ['x' => 0, 'y' => 480, 'w' => 300, 'h' => 100])['height']);
    }

    // Uses the real Node script, so it is skipped where node or sharp is missing.
    public function test_specimens_are_cut_from_the_master_with_the_real_script(): void
    {
        if (! is_dir(base_path('node_modules/sharp')) || Process::run(['node', '--version'])->failed()) {
            $this->markTestSkipped('node and sharp are needed for the real image script.');
        }
        $website = $this->websiteWithGuideData();
        $capture = $website->pages()->first()->capture(Device::Desktop);
        $png = imagecreatetruecolor(2880, 2400);
        ob_start();
        imagepng($png);
        Storage::disk('masters')->put($capture->master_path, (string) ob_get_clean());

        $data = app(StyleGuideBuilder::class)->build($website)?->data;

        Storage::disk('public')->assertExists("sites/{$website->id}/style-guide/h1.avif");
        $this->assertNotNull(collect($data['type_scale'])->firstWhere('role', 'h1')['specimen']);
    }

    // ──────────────────────────────────────────────
    // 5. Job dispatch and rebuild command
    // ──────────────────────────────────────────────
    public function test_unpublishing_queues_a_rebuild(): void
    {
        Queue::fake();
        $page = $this->publishedPage();

        app(PageReviewService::class)->unpublish($page);

        Queue::assertPushedOn('publish', BuildStyleGuideJob::class, fn (BuildStyleGuideJob $job) => $job->websiteId === $page->website_id);
    }

    public function test_rebuild_command_builds_every_published_website(): void
    {
        $this->fakeSpecimens();
        $website = $this->websiteWithGuideData();

        $this->artisan('style-guides:rebuild')
            ->expectsOutputToContain("{$website->name}: built from 1 pages and 2 sections")
            ->assertSuccessful();

        $this->assertNotNull($website->styleGuide()->first());
        $this->artisan('style-guides:rebuild', ['--website' => 'nope'])->assertFailed();
    }
}
