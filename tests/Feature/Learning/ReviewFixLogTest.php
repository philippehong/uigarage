<?php

/**
 * ReviewFixLogTest
 *
 * Spec 008 story 1: every review fix is logged with its block context.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixture   - a page in review with a hero and a features block
 * 2. Cut fixes - a moved line keeps the page height and the heading
 * 3. Retype    - a type change logs both types and marks the section
 * 4. Reject    - reject and restore are logged once each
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
use App\Services\Review\PageReviewService;
use App\Services\Review\SectionCutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewFixLogTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Fixture
    // ──────────────────────────────────────────────
    private Page $page;

    private Section $hero;

    private Section $features;

    private SectionType $testimonials;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->page = Page::factory()->inReview()->create(['path' => '/pricing']);
        Capture::factory()->for($this->page)->create(['device' => Device::Desktop, 'height' => 8000, 'density' => 2, 'css_width' => 1440]);

        $hero = SectionType::factory()->create(['slug' => 'hero', 'name' => 'Hero']);
        $features = SectionType::factory()->create(['slug' => 'features-grid', 'name' => 'Features grid']);
        $this->testimonials = SectionType::factory()->create(['slug' => 'testimonials', 'name' => 'Testimonials']);

        $this->hero = Section::factory()->for($this->page)->create([
            'position' => 0, 'slug' => 'hero', 'section_type_id' => $hero->id, 'landmark' => 'section',
            'boxes' => ['desktop' => ['x' => 0, 'y' => 0, 'width' => 1440, 'height' => 800]],
            'structured_data' => ['copy' => ['headings' => ['Build faster'], 'buttons' => ['Start now']]],
        ]);
        $this->features = Section::factory()->for($this->page)->create([
            'position' => 1, 'slug' => 'features-grid', 'section_type_id' => $features->id,
            'boxes' => ['desktop' => ['x' => 0, 'y' => 800, 'width' => 1440, 'height' => 1200]],
            'structured_data' => ['copy' => ['headings' => ['What our customers say']]],
        ]);

        $this->editor = User::factory()->editor()->create();
        $this->actingAs($this->editor);
    }

    // ──────────────────────────────────────────────
    // 2. Cut fixes
    // ──────────────────────────────────────────────
    public function test_a_moved_line_is_logged_with_page_height_and_block_context(): void
    {
        // Act
        app(SectionCutService::class)->apply($this->page, Device::Desktop, [
            ['id' => $this->hero->id, 'split_from' => null, 'top' => 0, 'bottom' => 860],
            ['id' => $this->features->id, 'split_from' => null, 'top' => 860, 'bottom' => 2000],
        ], $this->editor);

        // Assert
        $fix = SectionCutEdit::query()->where('section_id', $this->hero->id)->sole();
        $this->assertSame(SectionCutEdit::MOVE, $fix->action);
        $this->assertSame($this->page->website_id, $fix->website_id);
        $this->assertSame(4000, $fix->context['page_height']);
        $this->assertSame(['Build faster'], $fix->context['headings']);
        $this->assertSame(['Start now'], $fix->context['buttons']);
        $this->assertSame('/pricing', $fix->context['path']);
        $this->assertSame('hero', $fix->context['type']);
    }

    // ──────────────────────────────────────────────
    // 3. Retype
    // ──────────────────────────────────────────────
    public function test_a_type_change_is_logged_and_marks_the_section_as_the_editors(): void
    {
        // Act
        app(PageReviewService::class)->saveEdits($this->page, ['sections' => [
            ['id' => $this->features->id, 'section_type_id' => $this->testimonials->id, 'title' => null],
            ['id' => $this->hero->id, 'section_type_id' => $this->hero->section_type_id, 'title' => null],
        ]], false);

        // Assert
        $fix = SectionCutEdit::query()->sole();
        $this->assertSame(SectionCutEdit::RETYPE, $fix->action);
        $this->assertSame('features-grid', $fix->type_before);
        $this->assertSame('testimonials', $fix->type_after);
        $this->assertSame('what our customers say', $fix->heading);
        $this->assertSame($this->editor->id, $fix->user_id);
        $this->assertSame(Section::TYPE_FROM_EDITOR, $this->features->refresh()->type_source);
        $this->assertNull($this->hero->refresh()->type_source);
    }

    // ──────────────────────────────────────────────
    // 4. Reject
    // ──────────────────────────────────────────────
    public function test_reject_and_restore_are_each_logged_once(): void
    {
        $service = app(PageReviewService::class);

        $service->rejectSection($this->page, $this->features->id, 'Promo banner');
        $service->restoreSection($this->page, $this->features->id);
        $service->restoreSection($this->page, $this->features->id);

        $actions = SectionCutEdit::query()->orderBy('id')->pluck('action')->all();
        $this->assertSame([SectionCutEdit::REJECT, SectionCutEdit::RESTORE], $actions);
        $this->assertSame('Promo banner', SectionCutEdit::query()->where('action', SectionCutEdit::REJECT)->sole()->context['reason']);
    }
}
