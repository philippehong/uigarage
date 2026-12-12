<?php

/**
 * PageVersionsTest
 *
 * Spec 010: every published state of a page is kept. Publishing saves a
 * version, republishing the same pictures refreshes it, and a recapture
 * copies the old master before the station overwrites it.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Publish        - saves version 1 with dates and cuts
 * 2. Republish      - same pictures refresh the version, new ones add one
 * 3. Recapture      - the old master is copied before the upload
 * 4. Backfill       - pages:record-versions
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Versions;

use App\Enums\Device;
use App\Enums\PageStatus;
use App\Models\Capture;
use App\Models\Page;
use App\Models\Section;
use App\Services\Versions\PageVersions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithStation;
use Tests\TestCase;

class PageVersionsTest extends TestCase
{
    use InteractsWithStation;
    use RefreshDatabase;

    private function capturedPage(?Page $page = null): Page
    {
        $page ??= Page::factory()->create(['status' => PageStatus::Published, 'published_at' => now()]);
        $page->captures()->where('device', Device::Desktop->value)->delete();
        Capture::factory()->for($page)->create([
            'device' => Device::Desktop,
            'master_path' => "sites/{$page->website_id}/pages/{$page->id}/captures/desktop/master.png",
            'captured_at' => now()->subYear(),
        ]);
        Section::factory()->for($page)->create(['position' => 1, 'boxes' => ['desktop' => ['x' => 0, 'y' => 0, 'width' => 1440, 'height' => 600]]]);

        return $page->fresh();
    }

    // ──────────────────────────────────────────────
    // 1. Publish
    // ──────────────────────────────────────────────
    public function test_recording_saves_the_capture_dates_and_the_cuts(): void
    {
        // Arrange
        $page = $this->capturedPage();

        // Act
        $version = app(PageVersions::class)->record($page);

        // Assert
        $this->assertSame(1, $version->number);
        $this->assertSame('desktop', $version->captures[0]['device']);
        $this->assertSame($page->captures->first()->captured_at->toIso8601String(), $version->captures[0]['captured_at']);
        $this->assertCount(1, $version->sections);
        $this->assertSame(600, $version->sections[0]['boxes']['desktop']['height']);
    }

    // ──────────────────────────────────────────────
    // 2. Republish
    // ──────────────────────────────────────────────
    public function test_republishing_the_same_pictures_refreshes_the_last_version(): void
    {
        $page = $this->capturedPage();
        $versions = app(PageVersions::class);
        $versions->record($page);
        $page->sections()->first()->update(['title' => 'Fixed by an editor']);

        $versions->record($page->fresh());

        $this->assertSame(1, $page->versions()->count());
        $this->assertSame('Fixed by an editor', $page->versions()->first()->sections[0]['title']);
    }

    public function test_new_pictures_add_a_version(): void
    {
        $page = $this->capturedPage();
        $versions = app(PageVersions::class);
        $versions->record($page);
        $page->captures()->first()->update(['captured_at' => now()]);

        $versions->record($page->fresh());

        $this->assertSame([1, 2], $page->versions()->pluck('number')->all());
    }

    // ──────────────────────────────────────────────
    // 3. Recapture
    // ──────────────────────────────────────────────
    public function test_a_recapture_keeps_the_old_master_for_the_version(): void
    {
        // Arrange - a published page whose master is on disk, now claimed again
        Storage::fake('masters');
        $headers = $this->stationHeaders();
        $page = $this->capturedPage($this->claimedPage());
        $live = "sites/{$page->website_id}/pages/{$page->id}/captures/desktop/master.png";
        Storage::disk('masters')->put($live, 'old picture');
        app(PageVersions::class)->record($page);

        // Act - the station uploads the new picture
        $this->post("/api/station/pages/{$page->id}/masters/desktop", [
            'master' => UploadedFile::fake()->image('master.png', 2880, 4000),
            'css_width' => 1440,
            'density' => 2,
        ], $headers)->assertCreated();

        // Assert - the version has its own copy of the old picture
        $kept = "sites/{$page->website_id}/pages/{$page->id}/versions/1/desktop.png";
        $this->assertSame($kept, $page->versions()->first()->captures[0]['master_path']);
        $this->assertSame('old picture', Storage::disk('masters')->get($kept));
        $this->assertNotSame('old picture', Storage::disk('masters')->get($live));
    }

    public function test_a_page_never_published_copies_nothing(): void
    {
        Storage::fake('masters');
        $headers = $this->stationHeaders();
        $page = $this->capturedPage($this->claimedPage());
        Storage::disk('masters')->put("sites/{$page->website_id}/pages/{$page->id}/captures/desktop/master.png", 'old');

        $this->post("/api/station/pages/{$page->id}/masters/desktop", [
            'master' => UploadedFile::fake()->image('master.png', 2880, 4000),
            'css_width' => 1440,
            'density' => 2,
        ], $headers)->assertCreated();

        $this->assertSame([], Storage::disk('masters')->allFiles("sites/{$page->website_id}/pages/{$page->id}/versions"));
    }

    // ──────────────────────────────────────────────
    // 4. Backfill
    // ──────────────────────────────────────────────
    public function test_the_backfill_saves_one_version_per_published_page_once(): void
    {
        $page = $this->capturedPage();
        Page::factory()->create(['published_at' => null]);

        $this->artisan('pages:record-versions')->assertSuccessful();
        $this->artisan('pages:record-versions')->assertSuccessful();

        $this->assertSame(1, $page->versions()->count());
        $this->assertDatabaseCount('page_versions', 1);
    }
}
