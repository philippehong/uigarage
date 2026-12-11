<?php

/**
 * PageMemoryTest
 *
 * Spec 008 story 2: a recaptured page gets the editor's earlier fixes.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixture     - a reviewed page: one retype, one moved cut, one removal
 * 2. Replay      - types, names and cuts come back on matching blocks
 * 3. Guards      - a taller page keeps station cuts; station types stay
 * 4. fitBoxes()  - remembered boxes win overlaps
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Learning;

use App\Enums\Device;
use App\Models\Capture;
use App\Models\Page;
use App\Models\Section;
use App\Models\SectionCutEdit;
use App\Models\SectionType;
use App\Models\User;
use App\Services\Learning\PageMemory;
use App\Services\Review\PageReviewService;
use App\Services\Review\SectionCutService;
use App\Services\Station\StationResultWriter;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageMemoryTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Fixture
    // ──────────────────────────────────────────────
    // The station first saw: navbar 0-80, hero 80-900, features 900-2000
    // ("What our customers say"), promo 2000-2100 ("Black Friday"),
    // footer 2100-2500, on a 3000 px desktop page. The editor then made the
    // features block Testimonials named "Quotes", moved the hero/features
    // line to 950, and removed the promo.
    private Page $page;

    private Capture $capture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TaxonomySeeder::class);

        $this->page = Page::factory()->inReview()->create();
        $this->capture = Capture::factory()->for($this->page)->create(['device' => Device::Desktop, 'height' => 6000, 'density' => 2, 'css_width' => 1440]);

        app(StationResultWriter::class)->write($this->page, $this->stationResult());

        $editor = User::factory()->editor()->create();
        $this->actingAs($editor);
        $features = $this->section('what our customers say');
        $hero = $this->section('ship it');
        $promo = $this->section('black friday');

        app(PageReviewService::class)->saveEdits($this->page, ['sections' => [[
            'id' => $features->id,
            'section_type_id' => SectionType::where('slug', 'testimonials')->value('id'),
            'title' => 'Quotes',
        ]]], false);

        $rows = $this->page->sections()->orderBy('position')->get()
            ->reject(fn (Section $section) => $section->id === $promo->id)
            ->map(fn (Section $section) => [
                'id' => $section->id,
                'split_from' => null,
                'top' => $section->id === $features->id ? 950 : $section->boxes['desktop']['y'],
                'bottom' => $section->id === $hero->id ? 950 : $section->boxes['desktop']['y'] + $section->boxes['desktop']['height'],
            ])->values()->all();
        app(SectionCutService::class)->apply($this->page, Device::Desktop, $rows, $editor, [$promo->id]);
    }

    /** @return array<string, mixed> */
    private function stationResult(): array
    {
        $block = fn (int $position, string $type, int $y, int $height, string $heading) => [
            'position' => $position,
            'section_type' => $type,
            'boxes' => ['desktop' => ['x' => 0, 'y' => $y, 'width' => 1440, 'height' => $height]],
            'structured_data' => ['copy' => ['headings' => [$heading]]],
            'uncertain_fields' => ['section_type'],
        ];

        return [
            'title' => 'Acme',
            'page_type' => null,
            'is_truncated' => false,
            'tagger' => ['driver' => null, 'model' => null, 'prompt_version' => null],
            'sections' => [
                $block(1, 'navbar', 0, 80, 'Acme'),
                $block(2, 'hero', 80, 820, 'Ship it'),
                $block(3, 'features-grid', 900, 1100, 'What our customers say'),
                $block(4, 'cta-banner', 2000, 100, 'Black Friday'),
                $block(5, 'footer', 2100, 400, 'Company'),
            ],
        ];
    }

    private function section(string $heading): Section
    {
        return $this->page->sections()->get()->first(fn (Section $section) => mb_strtolower($section->structured_data['copy']['headings'][0]) === $heading)
            ?? $this->fail("No section with heading {$heading}");
    }

    // ──────────────────────────────────────────────
    // 2. Replay
    // ──────────────────────────────────────────────
    public function test_a_recapture_gets_back_the_editors_types_names_and_cuts(): void
    {
        // Act - the station captures the same page again
        app(StationResultWriter::class)->write($this->page, $this->stationResult());

        // Assert
        $features = $this->section('what our customers say');
        $this->assertSame('testimonials', $features->sectionType->slug);
        $this->assertSame(Section::TYPE_FROM_MEMORY, $features->type_source);
        $this->assertSame('Quotes', $features->title);
        $this->assertNotContains('section_type', $features->low_confidence_fields ?? []);
        $this->assertSame(950, $features->boxes['desktop']['y']);
        $this->assertSame(950, $this->section('ship it')->boxes['desktop']['height'] + 80);
        $this->assertSame(4, $this->page->sections()->count(), 'the removed promo stays removed');
        $this->assertSame(['navbar', 'hero', 'testimonials', 'footer'], $this->page->sections()->orderBy('position')->with('sectionType')->get()->pluck('sectionType.slug')->all());
    }

    // ──────────────────────────────────────────────
    // 3. Guards
    // ──────────────────────────────────────────────
    public function test_a_page_that_grew_keeps_the_station_cuts_but_still_gets_the_types(): void
    {
        // Arrange - the new screenshot is 10% taller
        $this->capture->update(['height' => 6600]);

        // Act
        app(StationResultWriter::class)->write($this->page, $this->stationResult());

        // Assert
        $features = $this->section('what our customers say');
        $this->assertSame('testimonials', $features->sectionType->slug);
        $this->assertSame(900, $features->boxes['desktop']['y']);
        $this->assertSame(5, $this->page->sections()->count());
    }

    public function test_a_first_capture_is_left_as_the_station_sent_it(): void
    {
        $page = Page::factory()->inReview()->create();
        Capture::factory()->for($page)->create(['device' => Device::Desktop, 'height' => 6000, 'density' => 2]);

        app(StationResultWriter::class)->write($page, $this->stationResult());

        $this->assertSame(5, $page->sections()->count());
        $this->assertSame(0, $page->sections()->whereNotNull('type_source')->count());
        $this->assertSame(0, SectionCutEdit::query()->where('page_id', $page->id)->count());
    }

    // ──────────────────────────────────────────────
    // 4. fitBoxes()
    // ──────────────────────────────────────────────
    public function test_remembered_boxes_win_overlaps_and_tiny_leftovers_are_dropped(): void
    {
        $fitted = PageMemory::fitBoxes([
            1 => ['y' => 0, 'height' => 900, 'remembered' => false],
            2 => ['y' => 850, 'height' => 300, 'remembered' => true],
            3 => ['y' => 1100, 'height' => 60, 'remembered' => false],
            4 => ['y' => 1160, 'height' => 400, 'remembered' => false],
        ]);

        $this->assertSame([
            1 => ['y' => 0, 'height' => 850],
            2 => ['y' => 850, 'height' => 300],
            4 => ['y' => 1160, 'height' => 400],
        ], $fitted);
    }

    public function test_same_height_allows_two_percent_or_forty_pixels(): void
    {
        $this->assertTrue(PageMemory::sameHeight(3000, 3040));
        $this->assertTrue(PageMemory::sameHeight(10000, 10200));
        $this->assertFalse(PageMemory::sameHeight(3000, 3100));
    }
}
