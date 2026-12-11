<?php

/**
 * WebsiteAndStationAdminTest
 *
 * Editors add websites from the admin, duplicates are refused, and only
 * admins manage station tokens.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Websites - clean domain, queued status, duplicate refused
 * 2. Stations - admin creates and revokes, editor kept out
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Admin;

use App\Enums\PageStatus;
use App\Enums\WebsiteStatus;
use App\Filament\Resources\Stations\Pages\ListStations;
use App\Filament\Resources\Websites\Pages\CreateWebsite;
use App\Filament\Resources\Websites\Pages\EditWebsite;
use App\Filament\Resources\Websites\Pages\ListWebsites;
use App\Jobs\PublishPageJob;
use App\Models\Industry;
use App\Models\Page;
use App\Models\PageType;
use App\Models\Station;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class WebsiteAndStationAdminTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Websites
    // ──────────────────────────────────────────────
    public function test_an_editor_adds_a_website_from_a_pasted_url(): void
    {
        // Arrange
        $this->actingAs(User::factory()->editor()->create());

        // Act
        Livewire::test(CreateWebsite::class)
            ->fillForm(['domain' => 'https://www.Linear.app/pricing'])
            ->call('create')
            ->assertHasNoFormErrors();

        // Assert - the bare domain is kept and the site waits for the station
        $website = Website::query()->sole();
        $this->assertSame('linear.app', $website->domain);
        $this->assertSame('linear', $website->slug);
        $this->assertSame(WebsiteStatus::Queued, $website->status);
    }

    public function test_a_website_already_in_the_library_is_refused(): void
    {
        // Arrange
        $this->actingAs(User::factory()->editor()->create());
        Website::factory()->create(['domain' => 'linear.app']);

        // Act + Assert
        Livewire::test(CreateWebsite::class)
            ->fillForm(['domain' => 'linear.app'])
            ->call('create')
            ->assertHasFormErrors(['domain']);
        $this->assertSame(1, Website::query()->count());
    }

    public function test_members_cannot_open_the_websites_screen(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/admin/websites')
            ->assertForbidden();
    }

    // ──────────────────────────────────────────────
    // 2. Stations
    // ──────────────────────────────────────────────
    public function test_an_admin_creates_and_revokes_a_station(): void
    {
        // Arrange
        $this->actingAs(User::factory()->admin()->create());

        // Act - create
        Livewire::test(ListStations::class)
            ->callAction('newStation', data: ['name' => 'Mac mini'])
            ->assertHasNoActionErrors()
            ->assertNotified();

        // Assert - only the hash is stored
        $station = Station::query()->sole();
        $this->assertSame('Mac mini', $station->name);
        $this->assertSame(64, strlen($station->token_hash));

        // Act - revoke
        Livewire::test(ListStations::class)->callTableAction('revoke', $station);

        // Assert
        $this->assertTrue($station->refresh()->isRevoked());
    }

    public function test_editors_cannot_manage_stations(): void
    {
        $this->actingAs(User::factory()->editor()->create())
            ->get('/admin/stations')
            ->assertForbidden();
    }

    // ──────────────────────────────────────────────
    // Approve all pages (spec 004, US1)
    // ──────────────────────────────────────────────
    public function test_an_editor_approves_every_page_of_a_website(): void
    {
        // Arrange
        Queue::fake();
        $this->actingAs(User::factory()->editor()->create());
        $website = Website::factory()->create(['industry_id' => Industry::factory()->create()->id]);
        $pages = Page::factory()->inReview()->for($website)->count(3)->create(['page_type_id' => PageType::factory()->create()->id]);

        // Act
        Livewire::test(EditWebsite::class, ['record' => $website->getRouteKey()])
            ->assertActionVisible('approveWebsite')
            ->callAction('approveWebsite')
            ->assertNotified();

        // Assert
        foreach ($pages as $page) {
            $this->assertSame(PageStatus::Approved, $page->fresh()?->status);
        }
        Queue::assertPushed(PublishPageJob::class, 3);
    }

    public function test_approve_all_is_hidden_when_nothing_waits_and_works_from_the_list(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->editor()->create());
        $empty = Website::factory()->create();
        $website = Website::factory()->create(['industry_id' => Industry::factory()->create()->id]);
        $page = Page::factory()->inReview()->for($website)->create(['page_type_id' => PageType::factory()->create()->id]);

        Livewire::test(ListWebsites::class)
            ->assertTableActionHidden('approveWebsite', $empty)
            ->callTableAction('approveWebsite', $website);

        $this->assertSame(PageStatus::Approved, $page->fresh()?->status);
    }
}
