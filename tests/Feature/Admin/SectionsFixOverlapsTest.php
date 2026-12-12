<?php

/**
 * SectionsFixOverlapsTest
 *
 * The overlap backfill: overlapping sections on a page in review get one
 * line in the blank space of the real master image, sections that do not
 * overlap stay where they are, and hand-cut devices and published pages
 * are left alone.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixture - a 1,200 px master with a blank band at 520-579
 * 2. Fixes   - overlap cut in the blank band, dry run changes nothing,
 *              hero starts below a navbar that floats over it, a strip
 *              with content joins its neighbours, a blank strip stays
 * 3. Skips   - hand-cut device, published page, clean page
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Admin;

use App\Enums\Device;
use App\Models\Capture;
use App\Models\Page;
use App\Models\Section;
use App\Models\SectionCutEdit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SectionsFixOverlapsTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Fixture
    // ──────────────────────────────────────────────
    // Striped rows read as content; the white rows 520-579 are the only
    // blank band, so a fixed line must land inside it. The upper section
    // runs to 700 and the lower one starts at 400: a 300 px overlap.
    private function pageWithOverlap(?Page $page = null): Page
    {
        Storage::fake(config('uigarage.publishing.masters_disk'));
        $page ??= Page::factory()->inReview()->create();

        $image = imagecreatetruecolor(360, 1200);
        $white = (int) imagecolorallocate($image, 255, 255, 255);
        $black = (int) imagecolorallocate($image, 0, 0, 0);
        imagefill($image, 0, 0, $white);
        for ($x = 0; $x < 360; $x += 20) {
            imagefilledrectangle($image, $x, 0, $x + 9, 519, $black);
            imagefilledrectangle($image, $x, 580, $x + 9, 1199, $black);
        }
        ob_start();
        imagepng($image);
        Storage::disk(config('uigarage.publishing.masters_disk'))->put("masters/{$page->id}/desktop.png", (string) ob_get_clean());

        Capture::factory()->for($page)->create([
            'device' => Device::Desktop,
            'master_path' => "masters/{$page->id}/desktop.png",
            'width' => 360, 'height' => 1200, 'css_width' => 360, 'density' => 1,
        ]);
        Section::factory()->for($page)->create(['position' => 0, 'slug' => 'hero', 'boxes' => ['desktop' => ['x' => 0, 'y' => 0, 'width' => 360, 'height' => 700]]]);
        Section::factory()->for($page)->create(['position' => 1, 'slug' => 'cards', 'boxes' => ['desktop' => ['x' => 0, 'y' => 400, 'width' => 360, 'height' => 800]]]);

        return $page;
    }

    /** @return array{0: array<string, int>, 1: array<string, int>} */
    private function boxes(Page $page): array
    {
        $sections = $page->sections()->orderBy('position')->get();

        return [$sections[0]->boxes['desktop'], $sections[1]->boxes['desktop']];
    }

    // ──────────────────────────────────────────────
    // 2. Fixes
    // ──────────────────────────────────────────────
    public function test_an_overlap_is_cut_in_the_blank_band(): void
    {
        $page = $this->pageWithOverlap();

        $this->artisan('sections:fix-overlaps')
            ->expectsOutputToContain('Fixed 1 overlap(s) on 1 page(s).')
            ->assertSuccessful();

        [$upper, $lower] = $this->boxes($page);
        $this->assertSame($upper['y'] + $upper['height'], $lower['y']);
        $this->assertGreaterThanOrEqual(520, $lower['y']);
        $this->assertLessThanOrEqual(580, $lower['y']);
        $this->assertSame(1200, $lower['y'] + $lower['height']);
        $this->assertSame(0, SectionCutEdit::query()->count());
    }

    public function test_a_dry_run_changes_nothing(): void
    {
        $page = $this->pageWithOverlap();

        $this->artisan('sections:fix-overlaps', ['--dry-run' => true])
            ->expectsOutputToContain('Would fix 1 overlap(s) on 1 page(s).')
            ->assertSuccessful();

        [$upper, $lower] = $this->boxes($page);
        $this->assertSame(700, $upper['height']);
        $this->assertSame(400, $lower['y']);
    }

    public function test_a_hero_starts_below_a_navbar_that_floats_over_it(): void
    {
        // Arrange - navbar and hero both start at y 0 (Raycast's home page)
        $page = $this->pageWithOverlap();
        $sections = $page->sections()->orderBy('position')->get();
        $sections[0]->update(['slug' => 'navbar', 'boxes' => ['desktop' => ['x' => 0, 'y' => 0, 'width' => 360, 'height' => 90]]]);
        $sections[1]->update(['slug' => 'hero', 'boxes' => ['desktop' => ['x' => 0, 'y' => 0, 'width' => 360, 'height' => 520]]]);

        // Act
        $this->artisan('sections:fix-overlaps', ['--dry-run' => true])
            ->expectsOutputToContain('Would fix 1 overlap(s) on 1 page(s).')
            ->assertSuccessful();
        $this->artisan('sections:fix-overlaps')->assertSuccessful();

        // Assert - the navbar keeps its box, the hero starts below it
        [$navbar, $hero] = $this->boxes($page);
        $this->assertSame(['y' => 0, 'height' => 90], ['y' => $navbar['y'], 'height' => $navbar['height']]);
        $this->assertSame(['y' => 90, 'height' => 430], ['y' => $hero['y'], 'height' => $hero['height']]);
    }

    public function test_a_strip_with_content_joins_its_neighbours(): void
    {
        // Arrange - sections 0-480 and 600-1200: rows 480-519 are content
        // (a button under the hero), 520-579 blank, so the line goes to 550
        $page = $this->pageWithOverlap();
        $sections = $page->sections()->orderBy('position')->get();
        $sections[0]->update(['boxes' => ['desktop' => ['x' => 0, 'y' => 0, 'width' => 360, 'height' => 480]]]);
        $sections[1]->update(['boxes' => ['desktop' => ['x' => 0, 'y' => 600, 'width' => 360, 'height' => 600]]]);

        // Act
        $this->artisan('sections:fix-overlaps', ['--dry-run' => true])
            ->expectsOutputToContain('Would fix 1 overlap(s) on 1 page(s).')
            ->assertSuccessful();
        $this->artisan('sections:fix-overlaps')->assertSuccessful();

        // Assert
        [$upper, $lower] = $this->boxes($page);
        $this->assertSame(550, $upper['y'] + $upper['height']);
        $this->assertSame(['y' => 550, 'height' => 650], ['y' => $lower['y'], 'height' => $lower['height']]);
    }

    public function test_a_blank_strip_stays(): void
    {
        // Arrange - the only strip is the blank band 520-579
        $page = $this->pageWithOverlap();
        $sections = $page->sections()->orderBy('position')->get();
        $sections[0]->update(['boxes' => ['desktop' => ['x' => 0, 'y' => 0, 'width' => 360, 'height' => 520]]]);
        $sections[1]->update(['boxes' => ['desktop' => ['x' => 0, 'y' => 580, 'width' => 360, 'height' => 620]]]);

        // Act + Assert
        $this->artisan('sections:fix-overlaps', ['--dry-run' => true])
            ->expectsOutputToContain('Would fix 0 overlap(s) on 0 page(s).')
            ->assertSuccessful();
        $this->artisan('sections:fix-overlaps')->assertSuccessful();
        $this->assertSame(580, $this->boxes($page)[1]['y']);
    }

    // ──────────────────────────────────────────────
    // 3. Skips
    // ──────────────────────────────────────────────
    public function test_a_device_cut_by_hand_is_left_alone(): void
    {
        $page = $this->pageWithOverlap();
        $edit = new SectionCutEdit(['device' => 'desktop', 'action' => SectionCutEdit::MOVE]);
        $edit->forceFill(['page_id' => $page->id, 'website_id' => $page->website_id])->save();

        $this->artisan('sections:fix-overlaps')
            ->expectsOutputToContain('Fixed 0 overlap(s) on 0 page(s).')
            ->assertSuccessful();

        $this->assertSame(400, $this->boxes($page)[1]['y']);
    }

    public function test_published_pages_are_left_alone(): void
    {
        $page = $this->pageWithOverlap(Page::factory()->published()->create());

        $this->artisan('sections:fix-overlaps')->assertSuccessful();

        $this->assertSame(400, $this->boxes($page)[1]['y']);
    }
}
