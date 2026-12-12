<?php

/**
 * StationAuthAndClaimTest
 *
 * Station sign-in and the "next website" claim.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Auth  - missing, wrong and revoked tokens get 401
 * 2. Claim - happy path, no work, stale reclaim, one station per website
 * 3. Two stations at once - each gets its own website, and neither can
 *    finish the other's
 * ---------------------------------------------------------
 *
 * @see App\Services\Station\StationClaimer
 */

namespace Tests\Feature\Station;

use App\Enums\PageStatus;
use App\Enums\WebsiteStatus;
use App\Models\Page;
use App\Models\Station;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithStation;
use Tests\TestCase;

class StationAuthAndClaimTest extends TestCase
{
    use InteractsWithStation;
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Auth
    // ──────────────────────────────────────────────
    public function test_missing_token_is_refused(): void
    {
        $this->postJson('/api/station/next')->assertUnauthorized();
    }

    public function test_wrong_token_is_refused(): void
    {
        $this->postJson('/api/station/next', [], ['Authorization' => 'Bearer nope'])->assertUnauthorized();
    }

    public function test_revoked_token_is_refused_and_claims_nothing(): void
    {
        // Arrange
        Website::factory()->create();
        [$station, $token] = Station::issueToken('Old mini');
        $station->forceFill(['revoked_at' => now()])->save();

        // Act
        $response = $this->postJson('/api/station/next', [], ['Authorization' => "Bearer {$token}"]);

        // Assert
        $response->assertUnauthorized();
        $this->assertSame(0, Website::where('status', WebsiteStatus::Capturing)->count());
    }

    public function test_a_call_records_last_seen(): void
    {
        $headers = $this->stationHeaders();

        $this->postJson('/api/station/next', [], $headers)->assertNoContent();

        $this->assertNotNull($this->station->fresh()?->last_seen_at);
    }

    // ──────────────────────────────────────────────
    // 2. Claim
    // ──────────────────────────────────────────────
    public function test_a_retake_sends_only_the_queued_page(): void
    {
        // Arrange - one page in review, one sent back for a new screenshot
        $headers = $this->stationHeaders();
        $website = Website::factory()->create(['status' => WebsiteStatus::Queued]);
        Page::factory()->inReview()->for($website)->create(['path' => '/']);
        $retake = Page::factory()->for($website)->create(['path' => '/pricing', 'status' => PageStatus::Queued]);

        // Act
        $response = $this->postJson('/api/station/next', [], $headers);

        // Assert - the station must not discover and recapture other pages
        $response->assertOk()
            ->assertJsonPath('only_listed', true)
            ->assertJsonCount(1, 'pages')
            ->assertJsonPath('pages.0.id', $retake->id);
    }

    public function test_find_new_pages_lets_the_station_read_the_menu_and_skip_known_pages(): void
    {
        // Arrange - a website with one page in review, queued by "Find new pages"
        $headers = $this->stationHeaders();
        $website = Website::factory()->create(['status' => WebsiteStatus::Queued]);
        $website->forceFill(['find_new_pages' => true])->save();
        Page::factory()->inReview()->for($website)->create(['path' => '/pricing']);

        // Act
        $response = $this->postJson('/api/station/next', [], $headers);

        // Assert - discovery is on, and the page we have is on the skip list
        $response->assertOk()
            ->assertJsonPath('only_listed', false)
            ->assertJsonPath('skip_paths', ['/pricing']);
    }

    public function test_next_claims_the_oldest_queued_website_with_its_home_page(): void
    {
        // Arrange
        $headers = $this->stationHeaders();
        $oldest = Website::factory()->create(['domain' => 'linear.app', 'created_at' => now()->subDay()]);
        Website::factory()->create();

        // Act
        $response = $this->postJson('/api/station/next', [], $headers);

        // Assert
        $response->assertOk()
            ->assertJsonPath('website.id', $oldest->id)
            ->assertJsonPath('website.domain', 'linear.app')
            ->assertJsonPath('pages.0.path', '/')
            ->assertJsonPath('pages.0.url', 'https://linear.app/')
            ->assertJsonPath('lessons.version', 1)
            // A first capture may discover more pages
            ->assertJsonPath('only_listed', false)
            ->assertJsonPath('lessons.skip_headings', []);

        $oldest->refresh();
        $this->assertSame(WebsiteStatus::Capturing, $oldest->status);
        $this->assertSame($this->station->id, $oldest->claimed_by_station_id);
        $this->assertSame(PageStatus::Capturing, $oldest->pages()->firstOrFail()->status);
        $this->assertSame('home', $oldest->pages()->firstOrFail()->slug);
    }

    public function test_next_returns_no_content_when_there_is_no_work(): void
    {
        $this->postJson('/api/station/next', [], $this->stationHeaders())->assertNoContent();
    }

    public function test_a_claimed_website_is_not_handed_out_twice(): void
    {
        // Arrange - one website, two stations
        Website::factory()->create();
        $first = $this->stationHeaders();
        $second = $this->stationHeaders();

        // Act
        $this->postJson('/api/station/next', [], $first)->assertOk();
        $response = $this->postJson('/api/station/next', [], $second);

        // Assert
        $response->assertNoContent();
    }

    public function test_a_stale_claim_is_handed_out_again(): void
    {
        // Arrange - claimed 3 hours ago by a station that died
        $headers = $this->stationHeaders();
        $dead = Station::factory()->create();
        $website = Website::factory()->create();
        $website->status = WebsiteStatus::Capturing;
        $website->claimed_by_station_id = $dead->id;
        $website->claimed_at = now()->subHours(3);
        $website->save();

        // Act
        $response = $this->postJson('/api/station/next', [], $headers);

        // Assert
        $response->assertOk()->assertJsonPath('website.id', $website->id);
        $this->assertSame($this->station->id, $website->fresh()?->claimed_by_station_id);
    }

    public function test_a_fresh_claim_is_not_handed_out_again(): void
    {
        // Arrange - claimed 10 minutes ago
        $headers = $this->stationHeaders();
        $website = Website::factory()->create();
        $website->status = WebsiteStatus::Capturing;
        $website->claimed_at = now()->subMinutes(10);
        $website->save();

        // Act + Assert
        $this->postJson('/api/station/next', [], $headers)->assertNoContent();
    }

    // ──────────────────────────────────────────────
    // 3. Two stations at once
    // ──────────────────────────────────────────────
    // A second station (for example a PC running Codex) works beside the
    // Mac. They must split the queue, never share a website.
    public function test_two_stations_get_two_different_websites(): void
    {
        // Arrange - two queued websites, two stations
        $older = Website::factory()->create(['created_at' => now()->subMinute()]);
        $newer = Website::factory()->create();
        $mac = $this->stationHeaders();
        $macStation = $this->station;
        $codex = $this->stationHeaders();
        $codexStation = $this->station;

        // Act
        $first = $this->postJson('/api/station/next', [], $mac)->assertOk();
        $second = $this->postJson('/api/station/next', [], $codex)->assertOk();

        // Assert - oldest first, and each website names the station that took it
        $first->assertJsonPath('website.id', $older->id);
        $second->assertJsonPath('website.id', $newer->id);
        $this->assertSame($macStation->id, $older->fresh()?->claimed_by_station_id);
        $this->assertSame($codexStation->id, $newer->fresh()?->claimed_by_station_id);
    }

    public function test_a_station_cannot_finish_a_website_another_station_claimed(): void
    {
        // Arrange - the Mac claims the only website
        $website = Website::factory()->create();
        $mac = $this->stationHeaders();
        $codex = $this->stationHeaders();
        $this->postJson('/api/station/next', [], $mac)->assertOk();

        // Act - the second station tries to finish it
        $response = $this->postJson("/api/station/websites/{$website->id}/finish", [], $codex);

        // Assert - refused, and the claim stays with the Mac
        $response->assertStatus(409);
        $this->assertSame(WebsiteStatus::Capturing, $website->fresh()?->status);
    }
}
