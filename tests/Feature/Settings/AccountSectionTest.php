<?php

/**
 * AccountSectionTest
 *
 * The Account section in the site's own look: its stable address, the old
 * dashboard sending people home, and Delete account refused while a Pro
 * plan still renews.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Addresses       - /account opens Profile, guests sign in first
 * 2. Delete and Pro  - renewing plan blocks, cancelled plan is fine
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountSectionTest extends TestCase
{
    use RefreshDatabase;

    private function payingMember(array $subscription = []): User
    {
        $user = User::factory()->create(['stripe_id' => 'cus_account']);
        $user->subscriptions()->create([
            'type' => 'pro',
            'stripe_id' => 'sub_account',
            'stripe_status' => 'active',
            ...$subscription,
        ]);

        return $user;
    }

    // ──────────────────────────────────────────────
    // 1. Addresses
    // ──────────────────────────────────────────────
    public function test_account_opens_the_profile_tab(): void
    {
        $this->get('/account')->assertRedirect('/login');

        $this->actingAs(User::factory()->create())
            ->get('/account')
            ->assertRedirect('/settings/profile');
    }

    // ──────────────────────────────────────────────
    // 2. Delete and Pro
    // ──────────────────────────────────────────────
    public function test_delete_is_refused_while_pro_still_renews(): void
    {
        $user = $this->payingMember();

        $this->actingAs($user)
            ->from('/settings/profile')
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasErrors(['password' => 'Cancel Pro in Billing first. You can delete your account after that.'])
            ->assertRedirect('/settings/profile');

        $this->assertNotNull($user->fresh());
    }

    public function test_delete_works_once_pro_is_cancelled(): void
    {
        $user = $this->payingMember(['ends_at' => now()->addMonth()]);

        $this->actingAs($user)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertNull($user->fresh());
        $this->assertGuest();
    }
}
