<?php

/**
 * PublishingLabelTest
 *
 * An approved page waits 2 to 5 minutes for its public images. The admin
 * shows "Publishing..." meanwhile, and "Publish failed" with the reason
 * when PublishPageJob failed.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Page::statusLabel() - publishing, failed, other statuses unchanged
 * 2. Pages list          - badge and auto refresh
 * 3. Review screen       - subheading
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Admin;

use App\Enums\PageStatus;
use App\Filament\Resources\Pages\Pages\ListPages;
use App\Filament\Resources\Pages\Pages\ReviewPage;
use App\Models\Capture;
use App\Models\Page;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PublishingLabelTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Page::statusLabel()
    // ──────────────────────────────────────────────
    public function test_the_label_says_publishing_then_failed_and_leaves_other_statuses_alone(): void
    {
        $publishing = Page::factory()->approved()->create();
        $failed = Page::factory()->approved()->create(['failure_message' => 'disk full']);
        $published = Page::factory()->status(PageStatus::Published)->create();

        $this->assertSame(['Publishing...', 'info'], [$publishing->statusLabel(), $publishing->statusColor()]);
        $this->assertSame(['Publish failed', 'danger'], [$failed->statusLabel(), $failed->statusColor()]);
        $this->assertSame([PageStatus::Published->label(), PageStatus::Published->color()], [$published->statusLabel(), $published->statusColor()]);
    }

    // ──────────────────────────────────────────────
    // 2. Pages list
    // ──────────────────────────────────────────────
    public function test_the_pages_list_shows_publishing_and_refreshes_itself(): void
    {
        // Arrange
        $this->actingAs(User::factory()->editor()->create());
        Page::factory()->approved()->create();

        // Act
        $component = Livewire::test(ListPages::class)->filterTable('status', PageStatus::Approved->value);

        // Assert
        $component->assertSee('Publishing...');
        $this->assertSame('10s', $component->instance()->getTable()->getPollingInterval());
    }

    public function test_the_list_does_not_poll_when_nothing_is_publishing(): void
    {
        $this->actingAs(User::factory()->editor()->create());
        Page::factory()->inReview()->create();

        $this->assertNull(Livewire::test(ListPages::class)->instance()->getTable()->getPollingInterval());
    }

    // ──────────────────────────────────────────────
    // 3. Review screen
    // ──────────────────────────────────────────────
    public function test_the_review_screen_explains_the_wait_or_the_failure(): void
    {
        $this->actingAs(User::factory()->editor()->create());
        $page = Page::factory()->approved()->create();
        Capture::factory()->for($page)->create();
        Section::factory()->for($page)->create(['position' => 0]);

        Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()])
            ->assertSee('Publishing... making the public images');

        $page->forceFill(['failure_message' => 'disk full'])->save();
        Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()])
            ->assertSee('Publish failed: disk full');
    }
}
