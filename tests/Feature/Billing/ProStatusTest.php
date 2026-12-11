<?php

/**
 * ProStatusTest
 *
 * Who counts as Pro (spec 009, FR-001) and what Billing shows for each
 * state (FR-005). Subscriptions are written straight to the table, the
 * way Cashier's webhook stores them.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. isPro() matrix       - member, staff, active, grace, past due, ended
 * 2. BillingStatus states - free, active, cancelling, past due, staff
 * 3. Shared props         - auth.plan
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Billing;

use App\Models\User;
use App\Services\Billing\BillingStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config([
            'billing.plans.monthly.price_id' => 'price_monthly',
            'billing.plans.yearly.price_id' => 'price_yearly',
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function memberWithSubscription(array $attributes): User
    {
        $user = User::factory()->create(['stripe_id' => 'cus_test']);
        $user->subscriptions()->create([
            'type' => 'pro',
            'stripe_id' => 'sub_'.$user->id,
            'stripe_price' => 'price_yearly',
            ...$attributes,
        ]);

        return $user;
    }

    // ──────────────────────────────────────────────
    // 1. isPro() matrix
    // ──────────────────────────────────────────────
    public function test_who_is_pro(): void
    {
        $this->assertFalse(User::factory()->create()->isPro());
        $this->assertTrue(User::factory()->admin()->create()->isPro());
        $this->assertTrue(User::factory()->editor()->create()->isPro());

        $this->assertTrue($this->memberWithSubscription(['stripe_status' => 'active'])->isPro());
        $this->assertTrue($this->memberWithSubscription(['stripe_status' => 'active', 'ends_at' => now()->addDays(5)])->isPro());
        $this->assertTrue($this->memberWithSubscription(['stripe_status' => 'past_due'])->isPro());

        $this->assertFalse($this->memberWithSubscription(['stripe_status' => 'canceled', 'ends_at' => now()->subDay()])->isPro());
        $this->assertFalse($this->memberWithSubscription(['stripe_status' => 'incomplete'])->isPro());
        $this->assertFalse($this->memberWithSubscription(['stripe_status' => 'unpaid'])->isPro());
    }

    public function test_a_subscription_of_another_type_is_not_pro(): void
    {
        $user = User::factory()->create();
        $user->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_x', 'stripe_status' => 'active']);

        $this->assertFalse($user->isPro());
    }

    // ──────────────────────────────────────────────
    // 2. BillingStatus states
    // ──────────────────────────────────────────────
    public function test_billing_states(): void
    {
        $this->assertSame('free', BillingStatus::for(User::factory()->create())['state']);
        $this->assertSame('staff', BillingStatus::for(User::factory()->admin()->create())['state']);

        $active = BillingStatus::for($this->memberWithSubscription(['stripe_status' => 'active']));
        $this->assertSame(['state' => 'active', 'interval' => 'yearly', 'ends_at' => null], $active);

        $endsAt = now()->addDays(9);
        $cancelling = BillingStatus::for($this->memberWithSubscription(['stripe_status' => 'active', 'ends_at' => $endsAt]));
        $this->assertSame('cancelling', $cancelling['state']);
        $this->assertSame($endsAt->toDateString(), $cancelling['ends_at']);

        $this->assertSame('past_due', BillingStatus::for($this->memberWithSubscription(['stripe_status' => 'past_due']))['state']);
        $this->assertSame('free', BillingStatus::for($this->memberWithSubscription(['stripe_status' => 'canceled', 'ends_at' => now()->subDay()]))['state']);
    }

    // ──────────────────────────────────────────────
    // 3. Shared props
    // ──────────────────────────────────────────────
    public function test_pages_share_the_plan(): void
    {
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('auth.plan', null));

        $this->actingAs(User::factory()->create())->get('/')
            ->assertInertia(fn (Assert $page) => $page->where('auth.plan', 'free')->where('auth.is_pro', false));

        $this->actingAs($this->memberWithSubscription(['stripe_status' => 'active']))->get('/')
            ->assertInertia(fn (Assert $page) => $page->where('auth.plan', 'pro')->where('auth.is_pro', true));

        $this->actingAs(User::factory()->editor()->create())->get('/')
            ->assertInertia(fn (Assert $page) => $page->where('auth.plan', 'staff'));
    }
}
