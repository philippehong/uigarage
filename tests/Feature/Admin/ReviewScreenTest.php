<?php

/**
 * ReviewScreenTest
 *
 * The review queue and review screen: who gets in, what the queue shows,
 * that edits, approve and reject work from the screen, and that clean
 * masters are only served to admin users.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Queue        - default filter and order, members kept out
 * 2. Review screen - renders, saves edits, approve, reject, read-only
 * 3. Master route - admin users only, 404 without a file
 * 4. Section reject - reason saved from the screen, Other needs a note (spec 004)
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Admin;

use App\Enums\Device;
use App\Enums\PageStatus;
use App\Enums\SectionRejectionReason;
use App\Filament\Resources\Pages\Pages\ListPages;
use App\Filament\Resources\Pages\Pages\ReviewPage;
use App\Jobs\PublishPageJob;
use App\Models\Capture;
use App\Models\Industry;
use App\Models\Page;
use App\Models\PageType;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ReviewScreenTest extends TestCase
{
    use RefreshDatabase;

    private function pageInReview(): Page
    {
        $page = Page::factory()->inReview()->create();
        Capture::factory()->for($page)->create(['master_path' => "sites/{$page->website_id}/pages/{$page->id}/captures/desktop/master.png"]);
        Section::factory()->for($page)->create(['title' => 'AI title', 'position' => 0, 'low_confidence_fields' => ['title']]);

        return $page;
    }

    // ──────────────────────────────────────────────
    // 1. Queue
    // ──────────────────────────────────────────────
    public function test_the_queue_shows_pages_in_review_oldest_first(): void
    {
        // Arrange
        $this->actingAs(User::factory()->editor()->create());
        // submitted_at is set by the station, not fillable, so force it here.
        $newer = Page::factory()->inReview()->create();
        $older = Page::factory()->inReview()->create();
        $older->forceFill(['submitted_at' => now()->subDay()])->save();
        $published = Page::factory()->published()->create();

        // Act
        $component = Livewire::test(ListPages::class);

        // Assert - read the table's own records to check the order
        $component->assertCanNotSeeTableRecords([$published]);
        $this->assertSame([$older->id, $newer->id], $component->instance()->getTableRecords()->pluck('id')->all());
    }

    public function test_members_cannot_open_the_queue(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/pages')->assertForbidden();
    }

    // ──────────────────────────────────────────────
    // 2. Review screen
    // ──────────────────────────────────────────────
    public function test_the_review_screen_renders_with_the_unsure_hint(): void
    {
        // Arrange
        $this->actingAs(User::factory()->editor()->create());
        $page = $this->pageInReview();

        // Act + Assert
        $this->get("/admin/pages/{$page->id}/review")
            ->assertOk()
            ->assertSee('AI unsure')
            ->assertSee(route('review.master', ['page' => $page, 'device' => 'desktop']), false);
    }

    public function test_an_editor_saves_edits_then_approves(): void
    {
        // Arrange
        Queue::fake();
        $editor = User::factory()->editor()->create();
        $this->actingAs($editor);
        $page = $this->pageInReview();
        $section = $page->sections()->sole();
        $industry = Industry::factory()->create(['parent_id' => Industry::factory()->create()->id]);

        // Act - repeater items have random keys, so edit the first one by key
        $component = Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()]);
        $itemKey = array_key_first($component->get('data.sections'));
        $component
            ->set('data.page_type_id', PageType::factory()->create()->id)
            ->set('data.website.industry_id', $industry->id)
            ->set("data.sections.{$itemKey}.title", 'Editor title')
            ->callAction('approve')
            ->assertHasNoFormErrors();

        // Assert - the edit was saved before approving
        $this->assertSame('Editor title', $section->refresh()->title);
        $this->assertSame($industry->id, $page->website->refresh()->industry_id);
        $this->assertSame('AI title', $section->ai_suggestions['title']);
        $this->assertSame(PageStatus::Approved, $page->refresh()->status);
        $this->assertSame($editor->id, $page->reviewed_by);
        Queue::assertPushed(PublishPageJob::class);
    }

    public function test_approve_is_blocked_until_required_tags_are_set(): void
    {
        // Arrange - no page type and no industry yet
        Queue::fake();
        $this->actingAs(User::factory()->editor()->create());
        $page = $this->pageInReview();

        // Act
        Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()])
            ->callAction('approve')
            ->assertHasErrors(['data.page_type_id', 'data.website.industry_id']);

        // Assert - nothing moved
        $this->assertSame(PageStatus::InReview, $page->refresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_reject_needs_a_reason(): void
    {
        // Arrange
        $this->actingAs(User::factory()->editor()->create());
        $page = $this->pageInReview();

        // Act + Assert - empty reason refused
        Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()])
            ->callAction('reject', data: ['reason' => ''])
            ->assertHasActionErrors(['reason' => 'required']);
        $this->assertSame(PageStatus::InReview, $page->refresh()->status);

        // Act + Assert - with a reason
        Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()])
            ->callAction('reject', data: ['reason' => 'Cookie banner covers the hero']);
        $this->assertSame(PageStatus::Rejected, $page->refresh()->status);
        $this->assertSame('Cookie banner covers the hero', $page->rejection_reason);
    }

    public function test_a_published_page_is_read_only(): void
    {
        // Arrange
        $this->actingAs(User::factory()->editor()->create());
        $page = Page::factory()->published()->create();

        // Act + Assert
        Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()])
            ->assertActionHidden('approve')
            ->assertActionHidden('reject')
            ->assertFormFieldIsDisabled('page_type_id');
    }

    // ──────────────────────────────────────────────
    // 3. Master route
    // ──────────────────────────────────────────────
    public function test_masters_are_served_to_admin_users_only(): void
    {
        // Arrange
        Storage::fake((string) config('uigarage.publishing.masters_disk'));
        $page = $this->pageInReview();
        $capture = $page->capture(Device::Desktop) ?? $page->captures()->sole();
        Storage::disk((string) config('uigarage.publishing.masters_disk'))
            ->put($capture->master_path, UploadedFile::fake()->image('master.png', 20, 20)->getContent());
        $url = route('review.master', ['page' => $page, 'device' => 'desktop']);

        // Act + Assert
        $this->get($url)->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->editor()->unverified()->create())->get($url)->assertRedirect();
        $this->actingAs(User::factory()->editor()->create())->get($url)
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex');
    }

    public function test_a_missing_master_is_a_404(): void
    {
        Storage::fake((string) config('uigarage.publishing.masters_disk'));
        $page = $this->pageInReview();

        $this->actingAs(User::factory()->editor()->create())
            ->get(route('review.master', ['page' => $page, 'device' => 'mobile']))
            ->assertNotFound();
    }

    // ──────────────────────────────────────────────
    // 4. Section reject (spec 004, US2)
    // ──────────────────────────────────────────────
    public function test_an_editor_rejects_one_section_and_approves_the_page(): void
    {
        // Arrange
        Queue::fake();
        $editor = User::factory()->editor()->create();
        $this->actingAs($editor);
        $page = $this->pageInReview();
        $section = $page->sections()->sole();

        // Act
        $component = Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()]);
        $itemKey = array_key_first($component->get('data.sections'));
        $component
            ->set('data.page_type_id', PageType::factory()->create()->id)
            ->set('data.website.industry_id', Industry::factory()->create(['parent_id' => Industry::factory()->create()->id])->id)
            ->set("data.sections.{$itemKey}.rejection_reason", SectionRejectionReason::WrongCut->value)
            ->set("data.sections.{$itemKey}.rejection_note", 'Cut through the heading')
            ->callAction('approve')
            ->assertHasNoFormErrors();

        // Assert
        $section->refresh();
        $this->assertSame(SectionRejectionReason::WrongCut, $section->rejection_reason);
        $this->assertSame('Cut through the heading', $section->rejection_note);
        $this->assertSame($editor->id, $section->rejected_by);
        $this->assertSame(PageStatus::Approved, $page->refresh()->status);
    }

    public function test_other_without_a_note_is_a_form_error(): void
    {
        $this->actingAs(User::factory()->editor()->create());
        $page = $this->pageInReview();

        $component = Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()]);
        $itemKey = array_key_first($component->get('data.sections'));
        $component
            ->set('data.page_type_id', PageType::factory()->create()->id)
            ->set('data.website.industry_id', Industry::factory()->create(['parent_id' => Industry::factory()->create()->id])->id)
            ->set("data.sections.{$itemKey}.rejection_reason", SectionRejectionReason::Other->value)
            ->callAction('approve')
            ->assertHasErrors(["data.sections.{$itemKey}.rejection_note"]);

        $this->assertSame(PageStatus::InReview, $page->refresh()->status);
    }
}
