<?php

/**
 * ProDownloadsTest
 *
 * Style guide downloads open to paying members, not only staff
 * (spec 009, US2, FR-010). Free members still get 403 and see the
 * locked panel without download links.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. setUp()         - a website with a built guide, preview flags on
 * 2. Download tests  - Pro member 200, free member 403
 * 3. Page props      - download links only for Pro
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Billing;

use App\Models\User;
use App\Models\Website;
use App\Services\StyleGuides\SpecimenCutter;
use App\Services\StyleGuides\StyleGuideBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Mockery\MockInterface;
use Tests\Concerns\CreatesStyleGuideFixtures;
use Tests\TestCase;

class ProDownloadsTest extends TestCase
{
    use CreatesStyleGuideFixtures;
    use RefreshDatabase;

    private Website $website;

    // ──────────────────────────────────────────────
    // 1. setUp()
    // ──────────────────────────────────────────────
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('public');
        $this->mock(SpecimenCutter::class, function (MockInterface $mock) {
            $mock->shouldReceive('cut')->andReturn([]);
            $mock->shouldReceive('clear');
        });
        config(['uigarage.preview_flags' => true]);
        Feature::flushCache();

        $this->website = $this->websiteWithGuideData();
        app(StyleGuideBuilder::class)->build($this->website);
    }

    private function proMember(): User
    {
        $user = User::factory()->create(['stripe_id' => 'cus_pro']);
        $user->subscriptions()->create(['type' => 'pro', 'stripe_id' => 'sub_pro', 'stripe_status' => 'active']);

        return $user;
    }

    // ──────────────────────────────────────────────
    // 2. Download tests
    // ──────────────────────────────────────────────
    // Free for everyone since spec 011 (Philippe, 2026-12-12).
    public function test_everyone_downloads_the_style_guide(): void
    {
        $url = "/sites/{$this->website->slug}/style-guide/design-md";

        $this->actingAs($this->proMember())->get($url)->assertOk();
        $this->actingAs(User::factory()->create())->get($url)->assertOk();
        auth()->logout();
        $this->get($url)->assertOk();
    }

    // ──────────────────────────────────────────────
    // 3. Page props
    // ──────────────────────────────────────────────
    public function test_download_links_are_sent_to_everyone(): void
    {
        $url = "/sites/{$this->website->slug}/style-guide";

        $this->actingAs($this->proMember())->get($url)
            ->assertInertia(fn (Assert $page) => $page->has('downloads', 4)->missing('is_pro'));
        $this->actingAs(User::factory()->create())->get($url)
            ->assertInertia(fn (Assert $page) => $page->has('downloads', 4));
    }
}
