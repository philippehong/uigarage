<?php

/**
 * DeletePageTest
 *
 * Deleting a page from the admin: the rows, the screenshots and every
 * public image go, the style guide is rebuilt for a live page, and the
 * button works from the review screen and the pages list.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixture  - a page with a capture, a section and files on both disks
 * 2. Service  - rows and files removed, style guide rebuilt when live
 * 3. Screens  - review screen moves on, pages list row action
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Admin;

use App\Enums\Device;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Pages\Pages\ListPages;
use App\Filament\Resources\Pages\Pages\ReviewPage;
use App\Jobs\BuildStyleGuideJob;
use App\Models\Capture;
use App\Models\Page;
use App\Models\Section;
use App\Models\User;
use App\Services\Pages\PageDeleter;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class DeletePageTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Fixture
    // ──────────────────────────────────────────────
    private function pageWithFiles(Page $page): Page
    {
        Storage::fake(config('uigarage.publishing.public_disk'));
        Storage::fake(config('uigarage.publishing.masters_disk'));

        Capture::factory()->for($page)->create(['device' => Device::Desktop, 'master_path' => "masters/{$page->id}/desktop.png"]);
        Section::factory()->for($page)->create(['position' => 0]);

        Storage::disk(config('uigarage.publishing.masters_disk'))->put("masters/{$page->id}/desktop.png", 'png');
        $folder = "sites/{$page->website_id}/pages/{$page->id}";
        Storage::disk(config('uigarage.publishing.public_disk'))->put("{$folder}/card.avif", 'avif');
        Storage::disk(config('uigarage.publishing.public_disk'))->put("{$folder}/sections/1/desktop-large.avif", 'avif');

        return $page;
    }

    // ──────────────────────────────────────────────
    // 2. Service
    // ──────────────────────────────────────────────
    public function test_deleting_a_page_removes_its_rows_and_files(): void
    {
        // Arrange - a second page of the same site keeps its own files
        Queue::fake();
        $page = $this->pageWithFiles(Page::factory()->inReview()->create());
        $other = Page::factory()->for($page->website)->inReview()->create();
        Storage::disk(config('uigarage.publishing.public_disk'))->put("sites/{$page->website_id}/pages/{$other->id}/card.avif", 'avif');

        // Act
        app(PageDeleter::class)->delete($page);

        // Assert
        $this->assertNull(Page::query()->find($page->id));
        $this->assertSame(0, Section::query()->where('page_id', $page->id)->count());
        $this->assertSame(0, Capture::query()->where('page_id', $page->id)->count());
        Storage::disk(config('uigarage.publishing.masters_disk'))->assertMissing("masters/{$page->id}/desktop.png");
        Storage::disk(config('uigarage.publishing.public_disk'))->assertMissing("sites/{$page->website_id}/pages/{$page->id}/card.avif");
        Storage::disk(config('uigarage.publishing.public_disk'))->assertExists("sites/{$page->website_id}/pages/{$other->id}/card.avif");
        Queue::assertNotPushed(BuildStyleGuideJob::class);
    }

    public function test_deleting_a_live_page_rebuilds_the_style_guide(): void
    {
        Queue::fake();
        $page = $this->pageWithFiles(Page::factory()->published()->create());

        app(PageDeleter::class)->delete($page);

        Queue::assertPushed(BuildStyleGuideJob::class, fn (BuildStyleGuideJob $job) => $job->websiteId === $page->website_id);
    }

    // ──────────────────────────────────────────────
    // 3. Screens
    // ──────────────────────────────────────────────
    public function test_delete_on_the_review_screen_opens_the_next_page(): void
    {
        // Arrange
        $this->actingAs(User::factory()->editor()->create());
        $page = $this->pageWithFiles(Page::factory()->inReview()->create());
        $next = Page::factory()->inReview()->create();

        // Act + Assert
        Livewire::test(ReviewPage::class, ['record' => $page->getRouteKey()])
            ->callAction('deletePage')
            ->assertNotified('Page deleted.')
            ->assertRedirect(PageResource::getUrl('review', ['record' => $next]));

        $this->assertNull(Page::query()->find($page->id));
    }

    public function test_delete_from_the_pages_list(): void
    {
        $this->actingAs(User::factory()->editor()->create());
        $page = $this->pageWithFiles(Page::factory()->inReview()->create());

        Livewire::test(ListPages::class)
            ->callAction(TestAction::make('deletePage')->table($page))
            ->assertNotified('Page deleted.');

        $this->assertNull(Page::query()->find($page->id));
    }
}
