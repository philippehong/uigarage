<?php

/**
 * StationUploadsTest
 *
 * Page registration, master uploads, failure reports and finishing a
 * website through the station API.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Register page - new, existing, other host, query string, unclaimed
 * 2. Master upload - happy, wrong width, not a PNG, reviewed page
 * 3. Failure       - saves step and reason, bad reason refused
 * 4. Finish        - in_review with a reviewable page, failed without
 * 5. Site icon     - stored on the public disk, bad files and strangers refused
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Station;

use App\Enums\CaptureStep;
use App\Enums\FailureReason;
use App\Enums\PageStatus;
use App\Enums\WebsiteStatus;
use App\Models\Capture;
use App\Models\Page;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithStation;
use Tests\TestCase;

class StationUploadsTest extends TestCase
{
    use InteractsWithStation;
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Register page
    // ──────────────────────────────────────────────
    public function test_station_registers_a_new_page(): void
    {
        // Arrange
        $headers = $this->stationHeaders();
        $website = $this->claimedPage()->website;

        // Act
        $response = $this->postJson("/api/station/websites/{$website->id}/pages", ['url' => 'https://www.linear.app/customers/'], $headers);

        // Assert
        $response->assertCreated()->assertJsonPath('path', '/customers')->assertJsonPath('slug', 'customers');
    }

    public function test_registering_a_known_path_returns_the_same_page(): void
    {
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();

        $this->postJson("/api/station/websites/{$page->website_id}/pages", ['url' => 'https://linear.app/pricing'], $headers)
            ->assertOk()
            ->assertJsonPath('id', $page->id);
    }

    public function test_a_page_on_another_host_or_with_a_query_is_refused(): void
    {
        $headers = $this->stationHeaders();
        $website = $this->claimedPage()->website;

        $this->postJson("/api/station/websites/{$website->id}/pages", ['url' => 'https://stripe.com/pricing'], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('url');
        $this->postJson("/api/station/websites/{$website->id}/pages", ['url' => 'https://linear.app/pricing?ref=x'], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('url');
    }

    public function test_a_station_cannot_write_to_a_website_it_did_not_claim(): void
    {
        // Arrange - queued website, nobody claimed it
        $headers = $this->stationHeaders();
        $website = Website::factory()->create(['domain' => 'linear.app']);

        // Act + Assert
        $this->postJson("/api/station/websites/{$website->id}/pages", ['url' => 'https://linear.app/'], $headers)
            ->assertStatus(409);
    }

    // ──────────────────────────────────────────────
    // 2. Master upload
    // ──────────────────────────────────────────────
    public function test_station_uploads_a_master_to_the_private_disk(): void
    {
        // Arrange
        Storage::fake('masters');
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();

        // Act
        $response = $this->post("/api/station/pages/{$page->id}/masters/mobile", [
            'master' => UploadedFile::fake()->image('master.png', 1170, 6000),
            'css_width' => 390,
            'density' => 3,
            'browser_version' => '131.0.6778.33',
        ], $headers);

        // Assert
        $response->assertCreated()->assertJsonPath('width', 1170)->assertJsonPath('height', 6000);
        $path = "sites/{$page->website_id}/pages/{$page->id}/captures/mobile/master.png";
        Storage::disk('masters')->assertExists($path);
        $this->assertDatabaseHas('captures', ['page_id' => $page->id, 'device' => 'mobile', 'master_path' => $path, 'density' => 3]);
    }

    public function test_a_master_with_the_wrong_css_width_is_refused(): void
    {
        Storage::fake('masters');
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();

        $this->post("/api/station/pages/{$page->id}/masters/desktop", [
            'master' => UploadedFile::fake()->image('master.png', 2560, 4000),
            'css_width' => 1280,
            'density' => 2,
        ], $headers)->assertUnprocessable()->assertJsonValidationErrors('css_width');
    }

    public function test_a_non_png_master_is_refused(): void
    {
        Storage::fake('masters');
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();

        $this->post("/api/station/pages/{$page->id}/masters/desktop", [
            'master' => UploadedFile::fake()->image('master.jpg', 2880, 4000),
            'css_width' => 1440,
            'density' => 2,
        ], $headers)->assertUnprocessable()->assertJsonValidationErrors('master');
    }

    public function test_a_reviewed_page_refuses_new_masters(): void
    {
        Storage::fake('masters');
        $headers = $this->stationHeaders();
        $page = $this->claimedPage(PageStatus::Approved);

        $this->post("/api/station/pages/{$page->id}/masters/desktop", [
            'master' => UploadedFile::fake()->image('master.png', 2880, 4000),
            'css_width' => 1440,
            'density' => 2,
        ], $headers)->assertStatus(409);

        $this->assertSame(1, Capture::count());
    }

    // ──────────────────────────────────────────────
    // 3. Failure
    // ──────────────────────────────────────────────
    public function test_station_reports_a_failed_page(): void
    {
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();

        $this->postJson("/api/station/pages/{$page->id}/failure", [
            'step' => 'capture', 'reason' => 'blocked', 'message' => 'HTTP 403',
        ], $headers)->assertOk()->assertJsonPath('status', 'failed');

        $page->refresh();
        $this->assertSame(PageStatus::Failed, $page->status);
        $this->assertSame(CaptureStep::Capture, $page->failed_step);
        $this->assertSame(FailureReason::Blocked, $page->failure_reason);
    }

    public function test_an_unknown_failure_reason_is_refused(): void
    {
        $headers = $this->stationHeaders();
        $page = $this->claimedPage();

        $this->postJson("/api/station/pages/{$page->id}/failure", ['step' => 'capture', 'reason' => 'gremlins'], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
    }

    // ──────────────────────────────────────────────
    // 4. Finish
    // ──────────────────────────────────────────────
    public function test_finish_moves_the_website_to_review_and_closes_open_pages(): void
    {
        // Arrange - one page in review, one never reported
        $headers = $this->stationHeaders();
        $page = $this->claimedPage(PageStatus::InReview);
        $forgotten = Page::factory()->for($page->website)->status(PageStatus::Capturing)->create();

        // Act
        $this->postJson("/api/station/websites/{$page->website_id}/finish", [], $headers)
            ->assertOk()->assertJsonPath('status', 'in_review');

        // Assert
        $this->assertSame(PageStatus::Failed, $forgotten->fresh()?->status);
        $this->assertSame(FailureReason::Timeout, $forgotten->fresh()?->failure_reason);
    }

    public function test_finish_without_any_reviewable_page_fails_the_website(): void
    {
        $headers = $this->stationHeaders();
        $page = $this->claimedPage(PageStatus::Failed);

        $this->postJson("/api/station/websites/{$page->website_id}/finish", [], $headers)->assertOk();

        $this->assertSame(WebsiteStatus::Failed, $page->website->fresh()?->status);
    }

    // ──────────────────────────────────────────────
    // 5. Site icon
    // ──────────────────────────────────────────────
    public function test_station_uploads_the_site_icon(): void
    {
        // Arrange
        Storage::fake('public');
        $headers = $this->stationHeaders();
        $website = $this->claimedPage()->website;

        // Act
        $response = $this->post("/api/station/websites/{$website->id}/icon", [
            'icon' => UploadedFile::fake()->image('icon.png', 256, 256),
        ], $headers);

        // Assert - an id-based path, so a renamed site keeps its icon
        $response->assertCreated()->assertJsonPath('icon_path', "sites/{$website->id}/icon.png");
        Storage::disk('public')->assertExists("sites/{$website->id}/icon.png");
        $this->assertSame("sites/{$website->id}/icon.png", $website->refresh()->icon_path);
    }

    public function test_an_icon_that_is_not_a_small_png_is_refused(): void
    {
        Storage::fake('public');
        $headers = $this->stationHeaders();
        $website = $this->claimedPage()->website;

        $this->post("/api/station/websites/{$website->id}/icon", ['icon' => UploadedFile::fake()->image('icon.jpg', 256, 256)], $headers + ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('icon');
        $this->post("/api/station/websites/{$website->id}/icon", ['icon' => UploadedFile::fake()->image('icon.png', 2000, 2000)], $headers + ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('icon');
        $this->assertNull($website->refresh()->icon_path);
    }

    public function test_a_station_cannot_set_the_icon_of_a_website_it_did_not_claim(): void
    {
        Storage::fake('public');
        $headers = $this->stationHeaders();
        $website = Website::factory()->create();

        $this->post("/api/station/websites/{$website->id}/icon", ['icon' => UploadedFile::fake()->image('icon.png', 256, 256)], $headers)
            ->assertStatus(409);
        $this->assertNull($website->refresh()->icon_path);
    }
}
