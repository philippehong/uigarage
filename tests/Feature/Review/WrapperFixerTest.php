<?php

/**
 * WrapperFixerTest
 *
 * sections:drop-wrappers deletes a section that only holds other
 * sections, keeps the ones inside, and leaves pages cut by hand alone.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Helpers   - a page with a wrapper over two real sections
 * 2. Wrappers  - removed, inner sections kept and renumbered
 * 3. Kept      - hero with a navbar, hand-cut pages, dry run
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Review;

use App\Models\Page;
use App\Models\Section;
use App\Models\SectionCutEdit;
use App\Services\Review\WrapperFixer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WrapperFixerTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Helpers
    // ──────────────────────────────────────────────
    private function section(Page $page, string $title, int $position, int $y, int $height): Section
    {
        return Section::factory()->for($page)->create([
            'title' => $title,
            'slug' => str($title)->slug()->value(),
            'position' => $position,
            'boxes' => ['desktop' => ['x' => 0, 'y' => $y, 'width' => 1440, 'height' => $height]],
        ]);
    }

    private function pageWithWrapper(): Page
    {
        $page = Page::factory()->inReview()->create();
        $this->section($page, 'Hero', 0, 0, 900);
        $this->section($page, 'Wrapper', 1, 900, 2000);
        $this->section($page, 'Features', 2, 900, 1000);
        $this->section($page, 'Pricing', 3, 1900, 1000);

        return $page;
    }

    // ──────────────────────────────────────────────
    // 2. Wrappers
    // ──────────────────────────────────────────────
    public function test_a_wrapper_is_deleted_and_the_sections_inside_stay(): void
    {
        $page = $this->pageWithWrapper();

        $this->artisan('sections:drop-wrappers')
            ->expectsOutputToContain('Removed 1 wrapper section(s) on 1 page(s).')
            ->assertSuccessful();

        $this->assertSame(['Hero', 'Features', 'Pricing'], $page->sections()->orderBy('position')->pluck('title')->all());
        $this->assertSame([0, 1, 2], $page->sections()->orderBy('position')->pluck('position')->all());
    }

    // ──────────────────────────────────────────────
    // 3. Kept
    // ──────────────────────────────────────────────
    public function test_a_hero_with_only_a_navbar_over_it_is_not_a_wrapper(): void
    {
        $page = Page::factory()->inReview()->create();
        $this->section($page, 'Navbar', 0, 0, 80);
        $this->section($page, 'Hero', 1, 0, 900);

        $this->assertCount(0, app(WrapperFixer::class)->wrappers($page));
    }

    public function test_a_page_cut_by_hand_is_left_alone(): void
    {
        $page = $this->pageWithWrapper();
        SectionCutEdit::query()->forceCreate([
            'page_id' => $page->id,
            'device' => 'desktop',
            'action' => SectionCutEdit::MOVE,
        ]);

        $this->assertSame(0, app(WrapperFixer::class)->fix($page));
        $this->assertSame(4, $page->sections()->count());
    }

    public function test_a_dry_run_counts_without_deleting(): void
    {
        $page = $this->pageWithWrapper();

        $this->artisan('sections:drop-wrappers --dry-run')
            ->expectsOutputToContain('Would remove 1 wrapper section(s)')
            ->assertSuccessful();

        $this->assertSame(4, $page->sections()->count());
    }
}
