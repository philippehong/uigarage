<?php

/**
 * WebsiteApprovalAndRejectionTest
 *
 * Spec 004 review changes: approving every ready page of a website at
 * once (service, review screen button, websites table action), rejecting
 * one section with a required reason, several website styles, and the
 * review:lessons file built from those reasons.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Helpers          - a website with pages in review
 * 2. approveWebsite() - ready pages approved, others skipped, needs industry
 * 3. Admin buttons    - review screen and websites table
 * 4. Section reject   - reason required, saved, cleared when un-rejected
 * 5. Website styles   - more than three are kept
 * 6. review:lessons   - rejections and type corrections in the file
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Admin;

use App\Enums\PageStatus;
use App\Exceptions\InvalidPageTransitionException;
use App\Filament\Resources\Pages\Pages\ReviewPage;
use App\Filament\Resources\Websites\Pages\ListWebsites;
use App\Jobs\PublishPageJob;
use App\Models\Industry;
use App\Models\Page;
use App\Models\PageType;
use App\Models\Section;
use App\Models\SectionType;
use App\Models\Style;
use App\Models\User;
use App\Models\Website;
use App\Services\Review\PageReviewService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class WebsiteApprovalAndRejectionTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Helpers
    // ──────────────────────────────────────────────
    // A website with its industry set and two pages in review: the first
    // has a page type (ready), the second has none (must be skipped).
    /** @return array{0: Website, 1: Page, 2: Page} */
    private function websiteInReview(bool $withIndustry = true): array
    {
        $website = Website::factory()->create();
        if ($withIndustry) {
            // The form only accepts sub-industries, like the real list.
            $industry = Industry::factory()->create(['parent_id' => Industry::factory()->create()->id]);
            $website->forceFill(['industry_id' => $industry->id])->save();
        }

        $ready = Page::factory()->inReview()->for($website)->create(['path' => '/']);
        $ready->forceFill(['page_type_id' => PageType::factory()->create()->id])->save();
        $notReady = Page::factory()->inReview()->for($website)->create(['path' => '/about']);
        Section::factory()->for($ready)->create(['position' => 1]);

        return [$website, $ready, $notReady];
    }

    // ──────────────────────────────────────────────
    // 2. approveWebsite()
    // ──────────────────────────────────────────────
    public function test_it_approves_ready_pages_and_skips_the_rest(): void
    {
        // Arrange
        Queue::fake();
        [$website, $ready, $notReady] = $this->websiteInReview();
        $published = Page::factory()->published()->for($website)->create();

        // Act
        $result = app(PageReviewService::class)->approveWebsite($website, User::factory()->editor()->create());

        // Assert
        $this->assertSame(['approved' => 1, 'skipped' => ['/about']], $result);
        $this->assertSame(PageStatus::Approved, $ready->refresh()->status);
        $this->assertSame(PageStatus::InReview, $notReady->refresh()->status);
        $this->assertSame(PageStatus::Published, $published->refresh()->status);
        Queue::assertPushed(PublishPageJob::class, 1);
    }

    public function test_a_website_without_industry_cannot_be_approved(): void
    {
        // Arrange
        Queue::fake();
        [$website, $ready] = $this->websiteInReview(withIndustry: false);

        // Act + Assert
        $this->expectException(InvalidPageTransitionException::class);

        try {
            app(PageReviewService::class)->approveWebsite($website, User::factory()->editor()->create());
        } finally {
            $this->assertSame(PageStatus::InReview, $ready->refresh()->status);
            Queue::assertNothingPushed();
        }
    }

    // ──────────────────────────────────────────────
    // 3. Admin buttons
    // ──────────────────────────────────────────────
    public function test_the_review_screen_approves_the_whole_website(): void
    {
        // Arrange
        Queue::fake();
        $this->actingAs(User::factory()->editor()->create());
        [, $ready, $notReady] = $this->websiteInReview();

        // Act
        Livewire::test(ReviewPage::class, ['record' => $ready->getRouteKey()])
            ->callAction('approveWebsite')
            ->assertHasNoFormErrors();

        // Assert
        $this->assertSame(PageStatus::Approved, $ready->refresh()->status);
        $this->assertSame(PageStatus::InReview, $notReady->refresh()->status);
    }

    public function test_the_websites_table_approves_all_pages_in_review(): void
    {
        // Arrange
        Queue::fake();
        $this->actingAs(User::factory()->editor()->create());
        [$website, $ready] = $this->websiteInReview();
        $done = Website::factory()->published()->create();

        // Act
        $component = Livewire::test(ListWebsites::class);
        $component->assertTableActionHidden('approvePages', $done);
        $component->callTableAction('approvePages', $website);

        // Assert
        $this->assertSame(PageStatus::Approved, $ready->refresh()->status);
    }

    // ──────────────────────────────────────────────
    // 4. Section reject
    // ──────────────────────────────────────────────
    public function test_a_rejected_section_needs_a_reason(): void
    {
        // Arrange
        $this->actingAs(User::factory()->editor()->create());
        [, $ready] = $this->websiteInReview();
        $component = Livewire::test(ReviewPage::class, ['record' => $ready->getRouteKey()]);
        $key = array_key_first($component->get('data.sections'));
        $reject = TestAction::make('rejectSection')->schemaComponent("sections.{$key}.sectionActions");

        // Act
        $component->callAction($reject, data: ['reason' => '']);

        // Assert
        $component->assertHasActionErrors(['reason' => 'required']);
        $this->assertFalse($ready->sections()->sole()->is_hidden);
    }

    public function test_reject_section_saves_at_once_and_restore_clears_the_reason(): void
    {
        // Arrange
        $this->actingAs(User::factory()->editor()->create());
        [, $ready] = $this->websiteInReview();
        $component = Livewire::test(ReviewPage::class, ['record' => $ready->getRouteKey()]);
        $key = array_key_first($component->get('data.sections'));
        $at = "sections.{$key}.sectionActions";

        // Act - reject with a reason, no Save
        $component
            ->callAction(TestAction::make('rejectSection')->schemaComponent($at), data: ['reason' => 'Two sections in one, cut at the logos.'])
            ->assertHasNoActionErrors();

        // Assert - saved and mirrored in the form
        $section = $ready->sections()->sole();
        $this->assertTrue($section->is_hidden);
        $this->assertSame('Two sections in one, cut at the logos.', $section->rejection_reason);
        $this->assertTrue($component->get("data.sections.{$key}.is_hidden"));

        // Act - restore: the old reason must not teach the tagger anything
        $component->callAction(TestAction::make('restoreSection')->schemaComponent($at));

        // Assert
        $this->assertNull($section->refresh()->rejection_reason);
        $this->assertFalse($section->is_hidden);
    }

    public function test_sections_of_a_live_page_cannot_be_rejected(): void
    {
        // Arrange
        $page = Page::factory()->published()->create();
        $section = Section::factory()->for($page)->create();

        // Act + Assert
        $this->expectException(InvalidPageTransitionException::class);
        app(PageReviewService::class)->rejectSection($page, $section->id, 'Not wanted');
    }

    // ──────────────────────────────────────────────
    // 5. Website styles
    // ──────────────────────────────────────────────
    public function test_a_website_keeps_up_to_six_styles(): void
    {
        // Arrange
        [$website, $ready] = $this->websiteInReview();
        $styles = Style::factory()->count(7)->create()->pluck('id')->all();
        $service = app(PageReviewService::class);
        $state = $service->formState($ready);
        $state['website']['styles'] = $styles;

        // Act
        $service->saveEdits($ready, $state, includeWebsite: true);

        // Assert
        $this->assertSame(array_slice($styles, 0, 6), $website->styles()->orderBy('styles.id')->pluck('styles.id')->all());
    }

    // ──────────────────────────────────────────────
    // 6. review:lessons
    // ──────────────────────────────────────────────
    public function test_review_lessons_lists_rejections_and_type_corrections(): void
    {
        // Arrange
        [$website, $ready] = $this->websiteInReview();
        $features = SectionType::factory()->create(['name' => 'Features grid']);
        $logos = SectionType::factory()->create(['name' => 'Logo cloud']);
        Section::factory()->for($ready)->create([
            'position' => 2,
            'section_type_id' => $logos->id,
            'is_hidden' => true,
            'rejection_reason' => 'This is a cookie banner.',
        ]);
        Section::factory()->for($ready)->create([
            'position' => 3,
            'section_type_id' => $logos->id,
            'ai_suggestions' => ['section_type_id' => $features->id],
        ]);
        $path = storage_path('framework/testing/review-lessons.md');

        // Act
        $this->artisan('review:lessons', ['--output' => $path])->assertSuccessful();

        // Assert
        $lessons = File::get($path);
        $this->assertStringContainsString("{$website->name} / #2, guessed **Logo cloud**: This is a cookie banner.", $lessons);
        $this->assertStringContainsString('Guessed **Features grid**, editor chose **Logo cloud** (1x)', $lessons);
        File::delete($path);
    }
}
