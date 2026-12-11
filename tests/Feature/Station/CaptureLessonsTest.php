<?php

/**
 * CaptureLessonsTest
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixtures        - a section with a heading on a website
 * 2. typeByHeading() - corrected types win by majority, ties teach nothing
 * 3. skipHeadings()  - per website, everywhere after 3 sites, never bad cuts
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Station;

use App\Models\Page;
use App\Models\Section;
use App\Models\SectionType;
use App\Models\Website;
use App\Services\Station\CaptureLessons;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CaptureLessonsTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Fixtures
    // ──────────────────────────────────────────────
    /** @param array<string, mixed> $attributes */
    private function section(Website $website, string $heading, array $attributes = []): Section
    {
        return Section::factory()->for(Page::factory()->for($website))->create([
            'structured_data' => ['copy' => ['headings' => [$heading]]],
            ...$attributes,
        ]);
    }

    private function corrected(string $heading, SectionType $from, SectionType $to): void
    {
        $this->section(Website::factory()->create(), $heading, [
            'section_type_id' => $to->id,
            'ai_suggestions' => ['section_type_id' => $from->id],
        ]);
    }

    private function rejected(Website $website, string $heading, string $reason): void
    {
        $this->section($website, $heading, ['is_hidden' => true, 'rejection_reason' => $reason]);
    }

    // ──────────────────────────────────────────────
    // 2. typeByHeading()
    // ──────────────────────────────────────────────
    public function test_a_corrected_type_is_learned_for_its_heading(): void
    {
        // Arrange - two editors said testimonials, one said features grid
        $grid = SectionType::factory()->create(['slug' => 'features-grid']);
        $quotes = SectionType::factory()->create(['slug' => 'testimonials']);
        $hero = SectionType::factory()->create(['slug' => 'hero']);
        $this->corrected('What our  customers say', $grid, $quotes);
        $this->corrected('what our customers say', $hero, $quotes);
        $this->corrected('What our customers say', $quotes, $grid);

        // Ties teach nothing
        $this->corrected('Built for teams', $hero, $grid);
        $this->corrected('Built for teams', $grid, $hero);

        // Act + Assert
        $this->assertSame(['what our customers say' => 'testimonials'], app(CaptureLessons::class)->typeByHeading());
    }

    // ──────────────────────────────────────────────
    // 3. skipHeadings()
    // ──────────────────────────────────────────────
    public function test_rejected_headings_are_skipped_on_their_site_and_after_three_sites(): void
    {
        // Arrange
        $stripe = Website::factory()->create();
        $other = Website::factory()->create();
        $this->rejected($stripe, 'Join us at Sessions', 'Event promo, not a section');
        $this->rejected($stripe, 'Pricing', 'Bad cut: this is two sections');
        foreach (Website::factory()->count(3)->create() as $site) {
            $this->rejected($site, 'Accept cookies', 'Cookie banner');
        }

        $lessons = app(CaptureLessons::class);

        // Act + Assert - Stripe skips its promo, everyone skips cookies,
        // and a bad cut is never learned as a skip
        $this->assertSame(['accept cookies', 'join us at sessions'], $lessons->skipHeadings($stripe));
        $this->assertSame(['accept cookies'], $lessons->skipHeadings($other));
    }
}
