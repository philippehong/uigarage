<?php

/**
 * HorizonAccessTest
 *
 * Only verified admins can open the Horizon queue dashboard. It can retry and
 * delete jobs, so members, editors and guests are kept out.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. test_guests_cannot_open_horizon
 * 2. test_members_and_editors_cannot_open_horizon
 * 3. test_admins_can_open_horizon
 * 4. test_unverified_admins_cannot_open_horizon
 * ---------------------------------------------------------
 *
 * @see App\Providers\HorizonServiceProvider::gate()
 */

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HorizonAccessTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Guests
    // ──────────────────────────────────────────────
    public function test_guests_cannot_open_horizon(): void
    {
        $this->get('/horizon')->assertForbidden();
    }

    // ──────────────────────────────────────────────
    // 2. Members and editors
    // ──────────────────────────────────────────────
    // Editors review pages in Filament, but the queue is admin work.
    public function test_members_and_editors_cannot_open_horizon(): void
    {
        $this->actingAs(User::factory()->create())->get('/horizon')->assertForbidden();
        $this->actingAs(User::factory()->editor()->create())->get('/horizon')->assertForbidden();
    }

    // ──────────────────────────────────────────────
    // 3. Admins
    // ──────────────────────────────────────────────
    public function test_admins_can_open_horizon(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get('/horizon')->assertOk();
    }

    // ──────────────────────────────────────────────
    // 4. Unverified admins
    // ──────────────────────────────────────────────
    public function test_unverified_admins_cannot_open_horizon(): void
    {
        $this->actingAs(User::factory()->admin()->unverified()->create())
            ->get('/horizon')
            ->assertForbidden();
    }
}
