<?php

/**
 * PageReviewServiceTest
 *
 * Editor edits keep the AI's values, approve and reject only work from
 * review, and approve hands over to the publish job.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Edits     - AI values kept once, keywords approved, website fields
 * 2. Approve   - transition, reviewer, job dispatched, wrong state refused
 * 3. Reject    - reason required, transition
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Review;

use App\Enums\KeywordStatus;
use App\Enums\PageStatus;
use App\Enums\WebsiteStatus;
use App\Exceptions\InvalidPageTransitionException;
use App\Jobs\PublishPageJob;
use App\Models\Keyword;
use App\Models\Page;
use App\Models\Section;
use App\Models\SectionType;
use App\Models\Style;
use App\Models\User;
use App\Services\Review\PageReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PageReviewServiceTest extends TestCase
{
    use RefreshDatabase;

    private PageReviewService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PageReviewService;
    }

    // ──────────────────────────────────────────────
    // 1. Edits
    // ──────────────────────────────────────────────
    public function test_editing_a_field_keeps_the_ai_value_once(): void
    {
        // Arrange
        $page = Page::factory()->inReview()->create();
        $aiType = SectionType::factory()->create();
        $editorType = SectionType::factory()->create();
        $section = Section::factory()->for($page)->create(['section_type_id' => $aiType->id, 'title' => 'AI title']);
        $state = $this->service->formState($page);

        // Act - two edits in a row
        $state['sections'][0]['section_type_id'] = $editorType->id;
        $state['sections'][0]['title'] = 'Editor title';
        $this->service->saveEdits($page, $state, false);
        $state['sections'][0]['title'] = 'Second try';
        $this->service->saveEdits($page, $state, false);

        // Assert - the copy still holds what the AI said
        $section->refresh();
        $this->assertSame($editorType->id, $section->section_type_id);
        $this->assertSame('Second try', $section->title);
        $this->assertSame($aiType->id, $section->ai_suggestions['section_type_id']);
        $this->assertSame('AI title', $section->ai_suggestions['title']);
        $this->assertArrayNotHasKey('description', $section->ai_suggestions);
    }

    public function test_keywords_sent_by_a_caller_become_approved(): void
    {
        // Arrange - the review screen no longer sends keywords (spec 007),
        // but a caller that does still gets them approved.
        $page = Page::factory()->inReview()->create();
        Section::factory()->for($page)->create(['pending_keywords' => ['glowing border']]);
        $state = $this->service->formState($page);
        $this->assertArrayNotHasKey('keywords', $state['sections'][0]);

        // Act
        $state['sections'][0]['keywords'] = ['glowing border', 'Bento Grid'];
        $this->service->saveEdits($page, $state, false);

        // Assert
        $section = $page->sections()->firstOrFail();
        $this->assertEqualsCanonicalizing(['glowing border', 'bento grid'], $section->keywords->pluck('name')->all());
        $this->assertNull($section->pending_keywords);
        $this->assertSame(KeywordStatus::Approved, Keyword::where('name', 'bento grid')->firstOrFail()->status);
    }

    public function test_website_fields_save_only_when_allowed(): void
    {
        // Arrange
        $page = Page::factory()->inReview()->create();
        $style = Style::factory()->create();
        $state = $this->service->formState($page);
        $state['website']['description'] = 'A tool for issue tracking.';
        $state['website']['styles'] = [$style->id];

        // Act + Assert - not the first page: website unchanged
        $this->service->saveEdits($page, $state, false);
        $this->assertNull($page->website->fresh()?->description);

        // Act + Assert - first page: saved
        $this->service->saveEdits($page, $state, true);
        $this->assertSame('A tool for issue tracking.', $page->website->fresh()?->description);
        $this->assertSame([$style->id], $page->website->styles()->pluck('styles.id')->all());
    }

    public function test_a_section_id_from_another_page_is_ignored(): void
    {
        $page = Page::factory()->inReview()->create();
        $other = Section::factory()->create(['title' => 'Untouched']);

        $this->service->saveEdits($page, ['sections' => [['id' => $other->id, 'title' => 'Hacked']]], false);

        $this->assertSame('Untouched', $other->fresh()?->title);
    }

    // ──────────────────────────────────────────────
    // 2. Approve
    // ──────────────────────────────────────────────
    public function test_approve_moves_the_page_and_starts_publishing(): void
    {
        // Arrange
        Queue::fake();
        $page = Page::factory()->inReview()->create();
        $editor = User::factory()->editor()->create();

        // Act
        $this->service->approve($page, $editor);

        // Assert
        $page->refresh();
        $this->assertSame(PageStatus::Approved, $page->status);
        $this->assertSame($editor->id, $page->reviewed_by);
        $this->assertNull($page->published_at);
        Queue::assertPushed(PublishPageJob::class, fn (PublishPageJob $job) => $job->pageId === $page->id);
    }

    public function test_approve_is_refused_outside_review(): void
    {
        Queue::fake();
        $page = Page::factory()->published()->create();

        $this->expectException(InvalidPageTransitionException::class);

        try {
            $this->service->approve($page, User::factory()->editor()->create());
        } finally {
            Queue::assertNothingPushed();
        }
    }

    // ──────────────────────────────────────────────
    // 3. Reject
    // ──────────────────────────────────────────────
    public function test_reject_needs_a_reason(): void
    {
        $page = Page::factory()->inReview()->create();

        $this->expectException(InvalidPageTransitionException::class);

        $this->service->reject($page, User::factory()->editor()->create(), '   ');
    }

    public function test_reject_saves_the_reason(): void
    {
        $page = Page::factory()->inReview()->create();

        $this->service->reject($page, User::factory()->editor()->create(), 'Cookie wall covers the page');

        $page->refresh();
        $this->assertSame(PageStatus::Rejected, $page->status);
        $this->assertSame('Cookie wall covers the page', $page->rejection_reason);
    }

    // ──────────────────────────────────────────────
    // Retake screenshot
    // ──────────────────────────────────────────────
    public function test_retake_queues_the_page_and_un_rejects_the_section(): void
    {
        // Arrange - a section rejected because the video had not loaded
        $page = Page::factory()->inReview()->create();
        $page->website->forceFill(['status' => WebsiteStatus::InReview])->save();
        $section = Section::factory()->for($page)->create(['is_hidden' => true, 'rejection_reason' => 'Blank video']);
        $other = Section::factory()->for($page)->create(['is_hidden' => true, 'rejection_reason' => 'Cookie banner']);

        // Act
        $this->service->retake($page, $section->id, '  The video had not loaded  ');

        // Assert - queued for the station; only the retaken section is
        // un-rejected, so the station does not learn to skip it
        $this->assertSame(PageStatus::Queued, $page->refresh()->status);
        $this->assertSame(WebsiteStatus::Queued, $page->website->refresh()->status);
        $this->assertFalse($section->refresh()->is_hidden);
        $this->assertNull($section->rejection_reason);
        $this->assertTrue($other->refresh()->is_hidden);
        $this->assertSame('The video had not loaded', $page->retake_reason);
    }

    public function test_retake_is_refused_for_a_live_page(): void
    {
        $page = Page::factory()->published()->create();

        $this->expectException(InvalidPageTransitionException::class);
        $this->service->retake($page);
    }

    public function test_retake_waits_while_the_station_captures_the_website(): void
    {
        // Arrange
        $page = Page::factory()->inReview()->create();
        $page->website->forceFill(['status' => WebsiteStatus::Capturing])->save();

        // Act + Assert - nothing changes
        try {
            $this->service->retake($page);
            $this->fail('Expected the retake to be refused.');
        } catch (InvalidPageTransitionException) {
            $this->assertSame(PageStatus::InReview, $page->refresh()->status);
        }
    }
}
