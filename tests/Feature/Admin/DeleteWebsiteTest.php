<?php

/**
 * DeleteWebsiteTest
 *
 * Deleting a whole website from the admin: its pages, sections, captures,
 * public images and master screenshots go, other websites keep theirs,
 * the domain must be typed to confirm, and a site the station is
 * capturing is refused.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fixture  - a website with a page, a capture, a section and files
 * 2. Service  - rows and files removed, capturing refused
 * 3. Screens  - list row action, typed domain, edit page header action
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Admin;

use App\Enums\Device;
use App\Exceptions\InvalidPageTransitionException;
use App\Filament\Resources\Websites\Pages\EditWebsite;
use App\Filament\Resources\Websites\Pages\ListWebsites;
use App\Filament\Resources\Websites\WebsiteResource;
use App\Models\Capture;
use App\Models\Page;
use App\Models\Section;
use App\Models\User;
use App\Models\Website;
use App\Services\Websites\WebsiteDeleter;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class DeleteWebsiteTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Fixture
    // ──────────────────────────────────────────────
    // Each website gets one page with a master screenshot, a section and
    // public images, so the test can see which files survive.
    private function websiteWithFiles(?Website $website = null): Website
    {
        $website ??= Website::factory()->create();
        $page = Page::factory()->for($website)->inReview()->create();

        Capture::factory()->for($page)->create(['device' => Device::Desktop, 'master_path' => "masters/{$page->id}/desktop.png"]);
        Section::factory()->for($page)->create(['position' => 0]);

        Storage::disk(config('uigarage.publishing.masters_disk'))->put("masters/{$page->id}/desktop.png", 'png');
        Storage::disk(config('uigarage.publishing.public_disk'))->put("sites/{$website->id}/pages/{$page->id}/card.avif", 'avif');
        Storage::disk(config('uigarage.publishing.public_disk'))->put("sites/{$website->id}/icon.png", 'png');

        return $website;
    }

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('uigarage.publishing.public_disk'));
        Storage::fake(config('uigarage.publishing.masters_disk'));
    }

    // ──────────────────────────────────────────────
    // 2. Service
    // ──────────────────────────────────────────────
    public function test_deleting_a_website_removes_its_rows_and_files(): void
    {
        // Arrange - a second website keeps everything
        $website = $this->websiteWithFiles();
        $other = $this->websiteWithFiles();
        $pageIds = $website->pages()->pluck('id')->all();
        $otherPage = $other->pages()->firstOrFail();

        // Act
        $deleted = app(WebsiteDeleter::class)->delete($website);

        // Assert
        $this->assertSame(1, $deleted);
        $this->assertNull(Website::query()->find($website->id));
        $this->assertSame(0, Page::query()->whereIn('id', $pageIds)->count());
        $this->assertSame(0, Section::query()->whereIn('page_id', $pageIds)->count());
        $this->assertSame(0, Capture::query()->whereIn('page_id', $pageIds)->count());
        Storage::disk(config('uigarage.publishing.masters_disk'))->assertMissing("masters/{$pageIds[0]}/desktop.png");
        Storage::disk(config('uigarage.publishing.public_disk'))->assertMissing("sites/{$website->id}/icon.png");
        Storage::disk(config('uigarage.publishing.public_disk'))->assertExists("sites/{$other->id}/icon.png");
        Storage::disk(config('uigarage.publishing.masters_disk'))->assertExists("masters/{$otherPage->id}/desktop.png");
        $this->assertNotNull(Website::query()->find($other->id));
    }

    public function test_a_website_being_captured_is_not_deleted(): void
    {
        $website = $this->websiteWithFiles(Website::factory()->capturing()->create());

        $this->expectException(InvalidPageTransitionException::class);

        try {
            app(WebsiteDeleter::class)->delete($website);
        } finally {
            $this->assertNotNull(Website::query()->find($website->id));
        }
    }

    // ──────────────────────────────────────────────
    // 3. Screens
    // ──────────────────────────────────────────────
    public function test_delete_from_the_websites_list_needs_the_domain(): void
    {
        // Arrange
        $this->actingAs(User::factory()->editor()->create());
        $website = $this->websiteWithFiles();

        // Act + Assert - a wrong domain keeps the site
        Livewire::test(ListWebsites::class)
            ->callAction(TestAction::make('deleteWebsite')->table($website), ['domain' => 'wrong.com'])
            ->assertHasFormErrors(['domain']);
        $this->assertNotNull(Website::query()->find($website->id));

        // Act + Assert - the right domain deletes it
        Livewire::test(ListWebsites::class)
            ->callAction(TestAction::make('deleteWebsite')->table($website), ['domain' => $website->domain])
            ->assertHasNoFormErrors()
            ->assertNotified("{$website->domain} deleted with 1 page.");
        $this->assertNull(Website::query()->find($website->id));
    }

    public function test_delete_from_the_edit_page_goes_back_to_the_list(): void
    {
        $this->actingAs(User::factory()->editor()->create());
        $website = $this->websiteWithFiles();

        Livewire::test(EditWebsite::class, ['record' => $website->getRouteKey()])
            ->callAction('deleteWebsite', ['domain' => $website->domain])
            ->assertRedirect(WebsiteResource::getUrl('index'));

        $this->assertNull(Website::query()->find($website->id));
    }

    public function test_a_capturing_website_shows_a_warning_instead(): void
    {
        $this->actingAs(User::factory()->editor()->create());
        $website = $this->websiteWithFiles(Website::factory()->capturing()->create());

        Livewire::test(ListWebsites::class)
            ->callAction(TestAction::make('deleteWebsite')->table($website), ['domain' => $website->domain])
            ->assertNotified('Not deleted');

        $this->assertNotNull(Website::query()->find($website->id));
    }
}
