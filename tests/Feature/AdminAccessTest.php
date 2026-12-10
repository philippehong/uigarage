<?php

/**
 * AdminAccessTest
 *
 * Only verified editors and admins can open the Filament admin. Members and
 * guests are kept out, so nobody else can approve pages for publishing.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. test_guests_are_sent_to_the_admin_login
 * 2. test_members_cannot_open_the_admin
 * 3. test_editors_and_admins_can_open_the_admin
 * 4. test_unverified_staff_cannot_open_the_admin
 * ---------------------------------------------------------
 *
 * @see App\Models\User::canAccessPanel()
 */

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Guests
    // ──────────────────────────────────────────────
    public function test_guests_are_sent_to_the_admin_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    // ──────────────────────────────────────────────
    // 2. Members
    // ──────────────────────────────────────────────
    // A normal sign-up must never reach the review queue.
    public function test_members_cannot_open_the_admin(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/admin')
            ->assertForbidden();
    }

    // ──────────────────────────────────────────────
    // 3. Editors and admins
    // ──────────────────────────────────────────────
    public function test_editors_and_admins_can_open_the_admin(): void
    {
        $this->actingAs(User::factory()->editor()->create())->get('/admin')->assertOk();
        $this->actingAs(User::factory()->admin()->create())->get('/admin')->assertOk();
    }

    // ──────────────────────────────────────────────
    // 4. Unverified staff
    // ──────────────────────────────────────────────
    // A promoted account still needs a verified email before it can approve.
    public function test_unverified_staff_cannot_open_the_admin(): void
    {
        $this->actingAs(User::factory()->admin()->unverified()->create())
            ->get('/admin')
            ->assertForbidden();
    }
}
