<?php

/**
 * DemoSeedCommandTest
 *
 * Checks `php artisan demo:seed`: it refuses outside local, builds the
 * demo websites through the real review flow, and is safe to run twice.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. setUp()                             - categories, fake queue and disk
 * 2. test_it_refuses_outside_local()
 * 3. test_it_creates_demo_websites()
 * 4. test_running_twice_adds_nothing()
 * 5. test_published_demo_pages_get_tiles_and_a_card()
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Console;

use App\Enums\PageStatus;
use App\Enums\UserRole;
use App\Jobs\PublishPageJob;
use App\Models\Page;
use App\Models\User;
use App\Models\Website;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoSeedCommandTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. setUp()
    // ──────────────────────────────────────────────
    // The queue is faked so approve() only records the publish job; the
    // image pipeline has its own tests.
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TaxonomySeeder::class);
        Queue::fake();
        Storage::fake((string) config('uigarage.publishing.masters_disk'));
    }

    // ──────────────────────────────────────────────
    // 2. Refuses outside local
    // ──────────────────────────────────────────────
    public function test_it_refuses_outside_local(): void
    {
        $this->artisan('demo:seed')->assertFailed();

        $this->assertSame(0, Website::query()->count());
    }

    // ──────────────────────────────────────────────
    // 3. Creates the demo websites
    // ──────────────────────────────────────────────
    public function test_it_creates_demo_websites(): void
    {
        $this->app['env'] = 'local';

        $this->artisan('demo:seed')->assertSuccessful();

        $this->assertSame(4, Website::query()->count());
        $this->assertSame(3, Page::query()->where('status', PageStatus::Approved)->count());
        $this->assertSame(1, Page::query()->where('status', PageStatus::InReview)->count());
        $this->assertSame(28, Page::query()->withCount('sections')->get()->sum('sections_count'));
        Queue::assertPushed(PublishPageJob::class, 3);

        $page = Page::query()->with('captures')->firstOrFail();
        Storage::disk((string) config('uigarage.publishing.masters_disk'))->assertExists($page->captures->first()->master_path);

        $admin = User::query()->where('email', 'demo-admin@example.test')->firstOrFail();
        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertNotNull($admin->email_verified_at);
    }

    // ──────────────────────────────────────────────
    // 4. Safe to run twice
    // ──────────────────────────────────────────────
    public function test_running_twice_adds_nothing(): void
    {
        $this->app['env'] = 'local';

        $this->artisan('demo:seed')->assertSuccessful();
        $this->artisan('demo:seed')->assertSuccessful();

        $this->assertSame(4, Website::query()->count());
        $this->assertSame(1, User::query()->where('email', 'demo-admin@example.test')->count());
    }

    // ──────────────────────────────────────────────
    // 5. Published demo pages get tiles and a card
    // ──────────────────────────────────────────────
    // The queue is faked, so we run each recorded publish job by hand.
    // This is the same path Horizon takes, and it proves the demo pages
    // show up on /pages with real tiles and a card image.
    public function test_published_demo_pages_get_tiles_and_a_card(): void
    {
        $this->app['env'] = 'local';
        Storage::fake((string) config('uigarage.publishing.public_disk'));

        $this->artisan('demo:seed')->assertSuccessful();

        Queue::assertPushed(PublishPageJob::class, function (PublishPageJob $job): bool {
            $this->app->call([$job, 'handle']);

            return true;
        });

        $published = Page::query()->whereNotNull('published_at')->get();
        $this->assertCount(3, $published);

        foreach ($published as $page) {
            $this->assertNotEmpty($page->images);
            $device = array_key_first($page->images);
            $this->assertNotEmpty($page->images[$device]['tiles']);
            Storage::disk((string) config('uigarage.publishing.public_disk'))
                ->assertExists($page->images[$device]['tiles'][0]['path']);
        }
    }
}
