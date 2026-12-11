<?php

/**
 * WebsiteIconTest
 *
 * The 256x256 website icon: the fetcher stores the PNG the Node script
 * writes, records a miss without losing an older icon, and throws on a
 * crashed script. Also covers the backfill command and the dispatch when
 * the station finishes a website.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Fetcher  - stores the icon, records a miss, throws on a crash
 * 2. Command  - only websites without an icon, reports failures
 * 3. Finish   - queues the icon job once, not for failed websites
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Websites;

use App\Enums\PageStatus;
use App\Exceptions\WebsiteIconException;
use App\Jobs\FetchWebsiteIconJob;
use App\Models\Website;
use App\Services\Websites\WebsiteIconFetcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\Concerns\InteractsWithStation;
use Tests\TestCase;

class WebsiteIconTest extends TestCase
{
    use InteractsWithStation;
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Fetcher
    // ──────────────────────────────────────────────
    public function test_the_fetcher_stores_the_icon_on_the_public_disk(): void
    {
        // Arrange - the fake script writes a PNG where it was told to
        Storage::fake(config('uigarage.publishing.public_disk'));
        $website = Website::factory()->create(['domain' => 'github.com']);
        Process::fake(function (PendingProcess $process) {
            $input = json_decode((string) $process->input, true);
            file_put_contents($input['out'], 'png-bytes');

            return Process::result(json_encode(['ok' => true, 'source' => 'apple-touch-icon']));
        });

        // Act
        $stored = app(WebsiteIconFetcher::class)->fetch($website);

        // Assert
        $this->assertTrue($stored);
        $this->assertSame("sites/{$website->id}/icon.png", $website->fresh()?->icon_path);
        $this->assertNotNull($website->fresh()?->icon_checked_at);
        Storage::disk(config('uigarage.publishing.public_disk'))->assertExists("sites/{$website->id}/icon.png");
        Process::assertRan(fn (PendingProcess $process) => str_contains((string) $process->input, 'https:\/\/github.com\/'));
    }

    public function test_a_miss_records_the_try_and_keeps_an_older_icon(): void
    {
        Storage::fake(config('uigarage.publishing.public_disk'));
        $website = Website::factory()->create();
        $website->forceFill(['icon_path' => 'sites/old/icon.png'])->save();
        Process::fake(['*' => Process::result(json_encode(['ok' => false, 'message' => 'No icon']))]);

        $this->assertFalse(app(WebsiteIconFetcher::class)->fetch($website));

        $this->assertSame('sites/old/icon.png', $website->fresh()?->icon_path);
        $this->assertNotNull($website->fresh()?->icon_checked_at);
    }

    public function test_a_crashed_script_throws(): void
    {
        Process::fake(['*' => Process::result('', 'boom', 1)]);

        $this->expectException(WebsiteIconException::class);

        app(WebsiteIconFetcher::class)->fetch(Website::factory()->create());
    }

    // ──────────────────────────────────────────────
    // 2. Command
    // ──────────────────────────────────────────────
    public function test_the_command_only_fetches_websites_without_an_icon(): void
    {
        // Arrange
        $without = Website::factory()->create();
        $with = Website::factory()->create();
        $with->forceFill(['icon_path' => 'sites/x/icon.png'])->save();
        $this->mock(WebsiteIconFetcher::class, fn (MockInterface $mock) => $mock->shouldReceive('fetch')
            ->once()->withArgs(fn (Website $website) => $website->is($without))->andReturn(true));

        // Act + Assert
        $this->artisan('websites:fetch-icons')->assertSuccessful();
    }

    public function test_the_command_fails_when_a_website_fails(): void
    {
        Website::factory()->count(2)->create();
        $this->mock(WebsiteIconFetcher::class, fn (MockInterface $mock) => $mock->shouldReceive('fetch')
            ->twice()->andThrow(new WebsiteIconException('boom')));

        $this->artisan('websites:fetch-icons')->assertFailed();
    }

    // ──────────────────────────────────────────────
    // 3. Finish
    // ──────────────────────────────────────────────
    public function test_finishing_a_website_queues_its_icon_once(): void
    {
        // Arrange
        Queue::fake();
        $headers = $this->stationHeaders();
        $page = $this->claimedPage(PageStatus::InReview);

        // Act
        $this->postJson("/api/station/websites/{$page->website_id}/finish", [], $headers)->assertOk();

        // Assert
        Queue::assertPushed(FetchWebsiteIconJob::class, 1);
    }

    public function test_a_failed_website_gets_no_icon_job(): void
    {
        Queue::fake();
        $headers = $this->stationHeaders();
        $page = $this->claimedPage(PageStatus::Failed);

        $this->postJson("/api/station/websites/{$page->website_id}/finish", [], $headers)->assertOk();

        Queue::assertNotPushed(FetchWebsiteIconJob::class);
    }
}
