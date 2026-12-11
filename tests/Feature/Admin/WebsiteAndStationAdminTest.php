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

use App\Enums\WebsiteStatus;
use App\Filament\Resources\Stations\Pages\ListStations;
use App\Filament\Resources\Websites\Pages\CreateWebsite;
use App\Filament\Resources\Websites\Pages\EditWebsite;
use App\Filament\Resources\Websites\Pages\ListWebsites;
use App\Models\Station;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
    // Edit: the website's own domain is not a duplicate
    // ──────────────────────────────────────────────
    // Regression: saving an existing website said "github.com is already in
    // the library", because the duplicate check also ran on edit, where the
    // domain is locked and always matches the website itself.
    public function test_saving_an_existing_website_keeps_its_domain(): void
    {
        $this->actingAs(User::factory()->editor()->create());
        $website = Website::factory()->create(['domain' => 'github.com', 'name' => 'GitHub']);

        Livewire::test(EditWebsite::class, ['record' => $website->getRouteKey()])
            ->fillForm(['name' => 'GitHub Inc'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('GitHub Inc', $website->fresh()?->name);
        $this->assertSame('github.com', $website->fresh()?->domain);
    }

    public function test_find_new_pages_queues_a_reviewed_website_once(): void
    {
        // Arrange
        $this->actingAs(User::factory()->editor()->create());
        $website = Website::factory()->create();
        $website->forceFill(['status' => WebsiteStatus::InReview])->save();

        // Act
        Livewire::test(ListWebsites::class)->callTableAction('findNewPages', $website);

        // Assert - queued for the station, with discovery on
        $fresh = $website->fresh();
        $this->assertSame(WebsiteStatus::Queued, $fresh?->status);
        $this->assertTrue((bool) $fresh?->find_new_pages);
    }

    public function test_find_new_pages_is_hidden_while_the_website_waits_for_the_station(): void
    {
        // Arrange - a new website is already queued
        $this->actingAs(User::factory()->editor()->create());
        $website = Website::factory()->create(['status' => WebsiteStatus::Queued]);

        // Act + Assert
        Livewire::test(ListWebsites::class)->assertTableActionHidden('findNewPages', $website);
    }
}
