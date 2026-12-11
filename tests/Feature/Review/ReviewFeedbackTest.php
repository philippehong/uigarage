<?php

/**
 * ReviewFeedbackTest
 *
 * Spec 004, US1 and US2: approve a whole website in one click, reject a
 * single section with a reason, and turn rejections into a lessons report.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Approve website - all ready pages, pages with no type skipped, no industry
 * 2. Reject section  - who and when saved, Other needs a note, clearing
 * 3. Publishing      - a rejected section is never published or public
 * 4. Lessons report  - grouped by reason, with examples and type corrections
 * 5. Website styles  - more than three styles are kept
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Review;

use App\Enums\PageStatus;
use App\Enums\SectionRejectionReason;
use App\Exceptions\InvalidPageTransitionException;
use App\Jobs\PublishPageJob;
use App\Models\Industry;
use App\Models\Page;
use App\Models\PageType;
use App\Models\Section;
use App\Models\SectionType;
use App\Models\Style;
use App\Models\User;
use App\Models\Website;
use App\Services\Publishing\PageImageBuilder;
use App\Services\Publishing\SectionImageBuilder;
use App\Services\Review\PageReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;
use Tests\TestCase;

class ReviewFeedbackTest extends TestCase
{
    use RefreshDatabase;

    private PageReviewService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PageReviewService;
    }

    // ──────────────────────────────────────────────
    // 1. Approve website
    // ──────────────────────────────────────────────
    public function test_approve_website_approves_every_ready_page(): void
    {
        // Arrange - two ready pages, one without a type, one already published
        Queue::fake();
        $website = Website::factory()->create(['industry_id' => Industry::factory()->create()->id]);
        $type = PageType::factory()->create();
        $ready = Page::factory()->inReview()->for($website)->count(2)->create(['page_type_id' => $type->id]);
        $untyped = Page::factory()->inReview()->for($website)->create(['page_type_id' => null]);
        $published = Page::factory()->published()->for($website)->create();
        $editor = User::factory()->editor()->create();

        // Act
        $result = $this->service->approveWebsite($website, $editor);

        // Assert
        $this->assertEqualsCanonicalizing($ready->pluck('id')->all(), $result->approved);
        $this->assertSame([$untyped->id], array_keys($result->skipped));
        foreach ($ready as $page) {
            $this->assertSame(PageStatus::Approved, $page->fresh()?->status);
        }
        $this->assertSame(PageStatus::InReview, $untyped->fresh()?->status);
        $this->assertSame(PageStatus::Published, $published->fresh()?->status);
        Queue::assertPushed(PublishPageJob::class, 2);
        $this->assertStringContainsString('2 pages approved.', $result->summary());
        $this->assertStringContainsString("#{$untyped->id}", $result->summary());
    }

    public function test_approve_website_does_nothing_without_an_industry(): void
    {
        Queue::fake();
        $website = Website::factory()->create(['industry_id' => null]);
        $page = Page::factory()->inReview()->for($website)->create(['page_type_id' => PageType::factory()->create()->id]);

        $result = $this->service->approveWebsite($website, User::factory()->editor()->create());

        $this->assertTrue($result->missingIndustry);
        $this->assertSame([], $result->approved);
        $this->assertSame(PageStatus::InReview, $page->fresh()?->status);
        Queue::assertNothingPushed();
    }

    // ──────────────────────────────────────────────
    // 2. Reject section
    // ──────────────────────────────────────────────
    public function test_rejecting_a_section_saves_reason_note_who_and_when(): void
    {
        // Arrange
        $page = Page::factory()->inReview()->create();
        $section = Section::factory()->for($page)->create();
        $editor = User::factory()->editor()->create();
        $state = $this->service->formState($page);
        $state['sections'][0]['rejection_reason'] = SectionRejectionReason::Merged->value;
        $state['sections'][0]['rejection_note'] = 'Logos strip is glued to the hero';

        // Act
        $this->service->saveEdits($page, $state, false, $editor);

        // Assert
        $section->refresh();
        $this->assertSame(SectionRejectionReason::Merged, $section->rejection_reason);
        $this->assertSame('Logos strip is glued to the hero', $section->rejection_note);
        $this->assertSame($editor->id, $section->rejected_by);
        $this->assertNotNull($section->rejected_at);
        $this->assertFalse($section->isPublishable());
    }

    public function test_other_needs_a_note(): void
    {
        $page = Page::factory()->inReview()->create();
        Section::factory()->for($page)->create();
        $state = $this->service->formState($page);
        $state['sections'][0]['rejection_reason'] = SectionRejectionReason::Other->value;
        $state['sections'][0]['rejection_note'] = '  ';

        $this->expectException(InvalidPageTransitionException::class);

        $this->service->saveEdits($page, $state, false, User::factory()->editor()->create());
    }

    public function test_clearing_the_reason_makes_the_section_publishable_again(): void
    {
        // Arrange - a rejected section
        $page = Page::factory()->inReview()->create();
        $section = Section::factory()->for($page)->create();
        $editor = User::factory()->editor()->create();
        $state = $this->service->formState($page);
        $state['sections'][0]['rejection_reason'] = SectionRejectionReason::WrongCut->value;
        $this->service->saveEdits($page, $state, false, $editor);

        // Act - the editor clears it
        $state['sections'][0]['rejection_reason'] = null;
        $this->service->saveEdits($page, $state, false, $editor);

        // Assert
        $section->refresh();
        $this->assertNull($section->rejection_reason);
        $this->assertNull($section->rejected_by);
        $this->assertNull($section->rejected_at);
        $this->assertTrue($section->isPublishable());
    }

    // ──────────────────────────────────────────────
    // 3. Publishing
    // ──────────────────────────────────────────────
    public function test_a_rejected_section_is_never_published(): void
    {
        // Arrange
        $page = Page::factory()->approved()->create();
        $kept = Section::factory()->for($page)->create();
        $rejected = Section::factory()->for($page)->create();
        $rejected->forceFill(['rejection_reason' => SectionRejectionReason::Duplicate, 'rejected_at' => now()])->save();
        $this->mock(SectionImageBuilder::class, fn (MockInterface $mock) => $mock->shouldReceive('build')->once()->andReturn([
            $kept->id => ['desktop' => ['large' => 'a.webp']],
        ]));
        $this->mock(PageImageBuilder::class, fn (MockInterface $mock) => $mock->shouldReceive('build')->once()->andReturn([]));

        // Act
        PublishPageJob::dispatchSync($page->id);

        // Assert
        $this->assertNotNull($kept->fresh()?->published_at);
        $this->assertNull($rejected->fresh()?->published_at);
        $this->assertFalse(Section::query()->publiclyVisible()->whereKey($rejected->id)->exists());
    }

    // ──────────────────────────────────────────────
    // 4. Lessons report
    // ──────────────────────────────────────────────
    public function test_the_lessons_report_groups_rejections_and_type_corrections(): void
    {
        // Arrange - two merged, one wrong cut, one type correction
        $website = Website::factory()->create(['domain' => 'acme.test']);
        $page = Page::factory()->inReview()->for($website)->create(['path' => '/pricing']);
        $hero = SectionType::factory()->create(['name' => 'Hero']);
        $logos = SectionType::factory()->create(['name' => 'Logo cloud']);
        foreach ([SectionRejectionReason::Merged, SectionRejectionReason::Merged, SectionRejectionReason::WrongCut] as $reason) {
            Section::factory()->for($page)->create()->forceFill([
                'rejection_reason' => $reason,
                'rejection_note' => $reason === SectionRejectionReason::WrongCut ? 'Cut through the heading' : null,
                'rejected_at' => now(),
            ])->save();
        }
        Section::factory()->for($page)->create([
            'section_type_id' => $logos->id,
            'ai_suggestions' => ['section_type_id' => $hero->id],
        ]);
        $path = storage_path('framework/testing/review-lessons.md');

        // Act
        $this->artisan('review:lessons', ['--path' => $path])->assertSuccessful();

        // Assert - biggest group first, with a hint, an example and the correction
        $report = (string) file_get_contents($path);
        $this->assertStringContainsString('## Rejected sections (3)', $report);
        $this->assertLessThan(strpos($report, '### Wrong cut (1)'), strpos($report, '### Two sections in one (2)'));
        $this->assertStringContainsString('Where to look:', $report);
        $this->assertStringContainsString('acme.test/pricing', $report);
        $this->assertStringContainsString('Cut through the heading', $report);
        $this->assertStringContainsString('Hero -> Logo cloud', $report);
        unlink($path);
    }

    // ──────────────────────────────────────────────
    // 5. Website styles
    // ──────────────────────────────────────────────
    public function test_a_website_keeps_more_than_three_styles(): void
    {
        $page = Page::factory()->inReview()->create();
        $styles = Style::factory()->count(5)->create()->pluck('id')->all();
        $state = $this->service->formState($page);
        $state['website']['styles'] = $styles;

        $this->service->saveEdits($page, $state, true);

        $this->assertEqualsCanonicalizing($styles, $page->website->styles()->pluck('styles.id')->all());
    }
}
