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
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Admin;

use App\Enums\Device;
use App\Enums\PageStatus;
use App\Exceptions\InvalidPageTransitionException;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Pages\Pages\ListPages;
use App\Filament\Resources\Pages\Pages\ReviewPage;
use App\Jobs\PublishPageJob;
use App\Models\Capture;
use App\Models\Industry;
use App\Models\Page;
use App\Models\PageType;
use App\Models\Section;
use App\Models\Style;
use App\Models\User;
use App\Models\Website;
use App\Services\Review\PageReviewService;
use Filament\Actions\Testing\TestAction;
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

    public function test_the_review_screen_shows_meta_and_the_auto_fill_hint(): void
    {
        // Arrange - spec 006: head tags read-only, suggested fields named
        $this->actingAs(User::factory()->editor()->create());
        $page = $this->pageInReview();
        $page->forceFill(['meta_description' => 'Plans for every team.', 'og_title' => 'Acme pricing'])->save();
        $page->website->forceFill(['autofill' => ['fields' => ['industry', 'styles'], 'driver' => 'claude-cli']])->save();

        // Act + Assert
        $this->get("/admin/pages/{$page->id}/review")
            ->assertOk()
            ->assertSee('Meta and social')
            ->assertSee('Plans for every team.')
            ->assertSee('Suggested by auto-fill, please check: main industry, styles.');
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

    public function test_there_is_no_page_level_reject_and_the_bar_is_sticky(): void
    {
        // Arrange
        $this->actingAs(User::factory()->editor()->create());
        $page = $this->pageInReview();

        // Act
        $component = Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()]);

        // Assert - rejecting is per section only (spec 007)
        $component->assertActionDoesNotExist('reject')
            ->assertActionVisible('approve')
            ->assertActionVisible('nextPage');
        $this->assertTrue($component->instance()->areFormActionsSticky());
    }

    public function test_approve_and_next_opens_the_next_page_in_the_queue(): void
    {
        // Arrange - this page is the oldest, another one waits after it
        Queue::fake();
        $this->actingAs(User::factory()->editor()->create());
        $industry = Industry::factory()->create(['parent_id' => Industry::factory()->create()->id]);
        $page = $this->pageInReview();
        $page->forceFill(['submitted_at' => now()->subHour(), 'page_type_id' => PageType::factory()->create()->id])->save();
        $page->website->update(['industry_id' => $industry->id]);
        $next = Page::factory()->inReview()->create();
        $next->forceFill(['submitted_at' => now()])->save();

        // Act
        $component = Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()])
            ->callAction('approve');

        // Assert
        $this->assertSame(PageStatus::Approved, $page->refresh()->status);
        $component->assertRedirect(PageResource::getUrl('review', ['record' => $next]));
    }

    public function test_next_page_skips_without_approving_and_wraps_around(): void
    {
        // Arrange - the current page is the newest, so next wraps to the oldest
        $this->actingAs(User::factory()->editor()->create());
        $oldest = Page::factory()->inReview()->create();
        $oldest->forceFill(['submitted_at' => now()->subDay()])->save();
        $page = $this->pageInReview();
        $page->forceFill(['submitted_at' => now()])->save();

        // Act
        $component = Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()])
            ->callAction('nextPage');

        // Assert
        $this->assertSame(PageStatus::InReview, $page->refresh()->status);
        $component->assertRedirect(PageResource::getUrl('review', ['record' => $oldest]));
    }

    public function test_approve_and_next_goes_to_the_list_when_the_queue_is_empty(): void
    {
        // Arrange
        Queue::fake();
        $this->actingAs(User::factory()->editor()->create());
        $industry = Industry::factory()->create(['parent_id' => Industry::factory()->create()->id]);
        $page = $this->pageInReview();
        $page->forceFill(['page_type_id' => PageType::factory()->create()->id])->save();
        $page->website->update(['industry_id' => $industry->id]);

        // Act + Assert
        Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()])
            ->callAction('approve')
            ->assertRedirect(PageResource::getUrl('index'));
    }

    public function test_section_cards_only_show_type_and_name(): void
    {
        // Arrange
        $this->actingAs(User::factory()->editor()->create());
        $page = $this->pageInReview();

        // Act
        $component = Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()]);
        $key = array_key_first($component->get('data.sections'));

        // Assert - style, keyword, description and reject toggle are gone
        $component->assertFormFieldExists("sections.{$key}.section_type_id")
            ->assertFormFieldExists("sections.{$key}.title")
            ->assertFormFieldDoesNotExist("sections.{$key}.styles")
            ->assertFormFieldDoesNotExist("sections.{$key}.keywords")
            ->assertFormFieldDoesNotExist("sections.{$key}.description");
    }

    public function test_saving_keeps_section_styles_keywords_and_descriptions(): void
    {
        // Arrange - data written before spec 007 removed these fields
        $this->actingAs(User::factory()->editor()->create());
        $page = $this->pageInReview();
        $section = $page->sections()->sole();
        $style = Style::factory()->create();
        $section->styles()->attach($style);
        $section->update(['description' => 'A pricing table.']);

        // Act
        $component = Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()]);
        $key = array_key_first($component->get('data.sections'));
        $industry = Industry::factory()->create(['parent_id' => Industry::factory()->create()->id]);
        $component
            ->set('data.page_type_id', PageType::factory()->create()->id)
            ->set('data.website.industry_id', $industry->id)
            ->set("data.sections.{$key}.title", 'Plans')
            ->call('save')
            ->assertHasNoFormErrors();

        // Assert
        $section->refresh();
        $this->assertSame('Plans', $section->title);
        $this->assertSame('A pricing table.', $section->description);
        $this->assertSame([$style->id], $section->styles()->pluck('styles.id')->all());
    }

    public function test_a_published_page_stays_editable(): void
    {
        // Arrange - a live page with one live section
        $this->actingAs(User::factory()->editor()->create());
        $industry = Industry::factory()->create(['parent_id' => Industry::factory()->create()->id]);
        $page = Page::factory()->published()->for(Website::factory()->published()->state(['industry_id' => $industry->id]))
            ->create(['page_type_id' => PageType::factory()->create()->id]);
        $section = Section::factory()->published()->for($page)->create(['title' => null, 'is_hidden' => false]);

        // Act - rename the section, and try to reject it through the form
        $component = Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()])
            ->assertFormFieldIsEnabled('page_type_id');
        $itemKey = array_key_first($component->get('data.sections'));
        $component
            ->set("data.sections.{$itemKey}.title", 'Product walkthrough')
            ->set("data.sections.{$itemKey}.is_hidden", true)
            ->set("data.sections.{$itemKey}.rejection_reason", 'Not wanted')
            ->call('save')
            ->assertHasNoFormErrors();

        // Assert - the name changed, the page is still live, the section still shows
        $section->refresh();
        $this->assertSame('Product walkthrough', $section->title);
        $this->assertFalse($section->is_hidden);
        $this->assertSame(PageStatus::Published, $page->refresh()->status);
    }

    public function test_a_queued_page_is_read_only(): void
    {
        // Arrange
        $this->actingAs(User::factory()->editor()->create());
        $page = Page::factory()->create(['status' => PageStatus::Queued]);

        // Act + Assert - the form is locked and the service refuses edits
        Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()])
            ->assertFormFieldIsDisabled('page_type_id');
        $this->expectException(InvalidPageTransitionException::class);
        app(PageReviewService::class)->saveEdits($page, [], includeWebsite: false);
    }

    public function test_row_buttons_say_review_edit_or_open(): void
    {
        $this->assertSame('Review', PageResource::actionLabel(Page::factory()->inReview()->make()));
        $this->assertSame('Edit', PageResource::actionLabel(Page::factory()->make(['status' => PageStatus::Published])));
        $this->assertSame('Edit', PageResource::actionLabel(Page::factory()->make(['status' => PageStatus::Approved])));
        $this->assertSame('Open', PageResource::actionLabel(Page::factory()->make(['status' => PageStatus::Capturing])));
    }

    public function test_section_boxes_link_to_their_settings(): void
    {
        // Arrange - a section with a desktop box on a page with a capture
        $this->actingAs(User::factory()->editor()->create());
        $page = $this->pageInReview();
        $section = $page->sections()->first();
        $section->forceFill(['boxes' => ['desktop' => ['x' => 0, 'y' => 0, 'width' => 100, 'height' => 50]]])->save();

        // Act + Assert - the box calls jumpTo(id) and the card has the anchor
        $this->get("/admin/pages/{$page->id}/review")
            ->assertOk()
            ->assertSee("jumpTo({$section->id})", false)
            ->assertSee("id=\"review-section-{$section->id}\"", false);
    }

    public function test_a_published_page_can_be_unpublished_back_to_review(): void
    {
        // Arrange
        $this->actingAs(User::factory()->editor()->create());
        $page = Page::factory()->published()->create();
        $section = Section::factory()->published()->for($page)->create();

        // Act
        Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()])
            ->assertActionVisible('unpublish')
            ->callAction('unpublish');

        // Assert - off the public site, editable again
        $page->refresh();
        $this->assertSame(PageStatus::InReview, $page->status);
        $this->assertNull($page->published_at);
        $this->assertNull($section->refresh()->published_at);
        $this->assertFalse(Page::query()->publiclyVisible()->whereKey($page->id)->exists());
    }

    public function test_view_public_page_shows_only_for_visible_pages(): void
    {
        // Arrange
        $this->actingAs(User::factory()->editor()->create());
        $published = Page::factory()->published()->for(Website::factory()->published())->create();

        // Act + Assert
        Livewire::test(ReviewPage::class, ['record' => $published->getRouteKey()])
            ->assertActionVisible('viewPublic')
            ->assertActionHasUrl('viewPublic', route('sites.page', ['website' => $published->website->slug, 'page' => $published->slug]));
        Livewire::test(ReviewPage::class, ['record' => $this->pageInReview()->getRouteKey()])
            ->assertActionHidden('viewPublic')
            ->assertActionHidden('unpublish');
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

    public function test_reject_and_retake_needs_a_reason_and_queues_the_page(): void
    {
        // Arrange - the button is on every section, no toggle first
        $this->actingAs(User::factory()->editor()->create());
        $page = $this->pageInReview();
        $component = Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()]);
        $key = array_key_first($component->get('data.sections'));
        $action = TestAction::make('retakeScreenshot')->schemaComponent("sections.{$key}.sectionActions");

        // Act + Assert - no reason, nothing happens
        $component->assertActionVisible($action)
            ->callAction($action, data: ['reason' => ''])
            ->assertHasActionErrors(['reason' => 'required']);
        $this->assertSame(PageStatus::InReview, $page->refresh()->status);

        // Act - with a reason (a fresh screen: the failed modal stays open)
        $component = Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()]);
        $key = array_key_first($component->get('data.sections'));
        $component->callAction(TestAction::make('retakeScreenshot')->schemaComponent("sections.{$key}.sectionActions"), data: ['reason' => 'Video still loading']);

        // Assert - queued with the reason, back to the list
        $page->refresh();
        $this->assertSame(PageStatus::Queued, $page->status);
        $this->assertSame('Video still loading', $page->retake_reason);
        $component->assertRedirect(PageResource::getUrl('index'));
    }

    public function test_retake_uses_the_rejection_reason_already_written(): void
    {
        // Arrange - the editor rejected the section and wrote why
        $this->actingAs(User::factory()->editor()->create());
        $page = $this->pageInReview();
        $component = Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()]);
        $key = array_key_first($component->get('data.sections'));
        $component->callAction(
            TestAction::make('rejectSection')->schemaComponent("sections.{$key}.sectionActions"),
            data: ['reason' => "A section can't be just a small title"],
        );

        // Act - no second reason typed in the modal
        $component->callAction(TestAction::make('retakeScreenshot')->schemaComponent("sections.{$key}.sectionActions"));

        // Assert - queued with the reason from the section
        $page->refresh();
        $component->assertHasNoActionErrors();
        $this->assertSame(PageStatus::Queued, $page->status);
        $this->assertSame("A section can't be just a small title", $page->retake_reason);
    }

    public function test_a_cut_screenshot_is_flagged_on_the_review_screen(): void
    {
        // Arrange - the station could not shoot the whole page
        $this->actingAs(User::factory()->editor()->create());
        $page = $this->pageInReview();
        $page->forceFill(['is_truncated' => true])->save();

        // Act + Assert
        Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()])
            ->assertSee('Screenshot cut');
    }

    public function test_a_whole_screenshot_shows_no_cut_warning(): void
    {
        $this->actingAs(User::factory()->editor()->create());
        $page = $this->pageInReview();

        Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()])
            ->assertDontSee('Screenshot cut');
    }
}
