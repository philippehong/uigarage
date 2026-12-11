<?php

/**
 * BillingRoutesTest
 *
 * Pricing, Checkout, welcome, Billing and the portal (spec 009, US1)
 * with the `pro-billing` flag on and off, for visitors, members, Pro
 * members and staff. Stripe is replaced by FakeBillingGateway.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. setUp()          - fake gateway, price ids
 * 2. Flag tests       - off in production for members, on for staff and preview
 * 3. Pricing tests    - viewer and prices
 * 4. Checkout tests   - who may start it, validation, redirect
 * 5. Welcome tests    - sync on arrival
 * 6. Billing tests    - page and portal
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Billing;

use App\Features\ProBilling;
use App\Models\User;
use App\Services\Billing\BillingGateway;
use App\Support\ReleaseFlags;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Tests\Fakes\FakeBillingGateway;
use Tests\TestCase;

class BillingRoutesTest extends TestCase
{
    use RefreshDatabase;

    private FakeBillingGateway $billing;

    // ──────────────────────────────────────────────
    // 1. setUp()
    // ──────────────────────────────────────────────
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config([
            'billing.plans.monthly.price_id' => 'price_monthly',
            'billing.plans.yearly.price_id' => 'price_yearly',
        ]);
        $this->billing = new FakeBillingGateway;
        $this->app->instance(BillingGateway::class, $this->billing);
    }

    private function previewFlags(): void
    {
        config(['uigarage.preview_flags' => true]);
        Feature::flushCache();
    }

    private function proMember(): User
    {
        $user = User::factory()->create(['stripe_id' => 'cus_pro']);
        $user->subscriptions()->create([
            'type' => 'pro', 'stripe_id' => 'sub_pro', 'stripe_status' => 'active', 'stripe_price' => 'price_monthly',
        ]);

        return $user;
    }

    // ──────────────────────────────────────────────
    // 2. Flag tests
    // ──────────────────────────────────────────────
    public function test_the_flag_is_staff_only_in_production_and_open_in_preview(): void
    {
        $this->assertTrue(ReleaseFlags::active(ProBilling::NAME, User::factory()->admin()->create()));
        $this->assertFalse(ReleaseFlags::active(ProBilling::NAME, User::factory()->create()));
        $this->assertFalse(ReleaseFlags::active(ProBilling::NAME, null));

        $this->previewFlags();
        $this->assertTrue(ReleaseFlags::active(ProBilling::NAME, User::factory()->create()));
        $this->assertTrue(ReleaseFlags::active(ProBilling::NAME, null));
    }

    public function test_every_billing_route_answers_404_when_the_flag_is_off(): void
    {
        $member = User::factory()->create();

        $this->get('/pricing')->assertNotFound();
        $this->actingAs($member)->get('/pricing')->assertNotFound();
        $this->actingAs($member)->post('/pro/checkout', ['interval' => 'yearly'])->assertNotFound();
        $this->actingAs($member)->get('/pro/welcome')->assertNotFound();
        $this->actingAs($member)->get('/settings/billing')->assertNotFound();
        $this->actingAs($member)->post('/settings/billing/portal')->assertNotFound();
        $this->assertSame([], $this->billing->checkouts);
    }

    public function test_every_billing_route_carries_the_flag(): void
    {
        foreach (['pricing', 'pro.checkout', 'pro.welcome', 'billing.show', 'billing.portal'] as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertContains('flag:pro-billing', $route->gatherMiddleware(), "Unflagged: {$name}");
        }
    }

    // ──────────────────────────────────────────────
    // 3. Pricing tests
    // ──────────────────────────────────────────────
    public function test_pricing_tells_each_viewer_what_to_do(): void
    {
        $this->previewFlags();

        $this->get('/pricing')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('pricing')
            ->where('viewer', 'guest')
            ->where('prices.monthly', 10)
            ->where('prices.yearly', 50)
            ->where('prices.yearly_per_month', '4.17')
            ->where('prices.yearly_saving_percent', 58)
            ->where('seo.noindex', false));

        $this->actingAs(User::factory()->create())->get('/pricing')
            ->assertInertia(fn (Assert $page) => $page->where('viewer', 'free'));
        $this->actingAs($this->proMember())->get('/pricing')
            ->assertInertia(fn (Assert $page) => $page->where('viewer', 'pro'));
    }

    // ──────────────────────────────────────────────
    // 4. Checkout tests
    // ──────────────────────────────────────────────
    public function test_a_member_is_sent_to_stripe_checkout(): void
    {
        $this->previewFlags();
        $member = User::factory()->create();

        $this->actingAs($member)
            ->post('/pro/checkout', ['interval' => 'yearly'], ['X-Inertia' => 'true'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', 'https://checkout.stripe.test/session');

        $this->assertSame('yearly', $this->billing->checkouts[0]['interval']);
        $this->assertSame(route('pro.welcome'), $this->billing->checkouts[0]['success']);
        $this->assertSame(route('pricing'), $this->billing->checkouts[0]['cancel']);
    }

    public function test_checkout_needs_a_valid_plan(): void
    {
        $this->previewFlags();

        $this->actingAs(User::factory()->create())
            ->post('/pro/checkout', ['interval' => 'weekly'])
            ->assertSessionHasErrors('interval');
        $this->assertSame([], $this->billing->checkouts);
    }

    public function test_visitors_and_unverified_accounts_cannot_start_checkout(): void
    {
        $this->previewFlags();

        $this->post('/pro/checkout', ['interval' => 'yearly'])->assertRedirect('/login');
        $this->actingAs(User::factory()->unverified()->create())
            ->post('/pro/checkout', ['interval' => 'yearly'])
            ->assertRedirect(route('verification.notice'));
        $this->assertSame([], $this->billing->checkouts);
    }

    public function test_pro_members_and_staff_go_to_billing_instead_of_paying_twice(): void
    {
        $this->previewFlags();

        $this->actingAs($this->proMember())->post('/pro/checkout', ['interval' => 'yearly'])->assertRedirect(route('billing.show'));
        $this->actingAs(User::factory()->admin()->create())->post('/pro/checkout', ['interval' => 'yearly'])->assertRedirect(route('billing.show'));
        $this->assertSame([], $this->billing->checkouts);
    }

    // ──────────────────────────────────────────────
    // 5. Welcome tests
    // ──────────────────────────────────────────────
    public function test_welcome_syncs_the_checkout_and_shows_pro(): void
    {
        $this->previewFlags();
        $this->billing->syncMakesPro = true;

        $this->actingAs(User::factory()->create())
            ->get('/pro/welcome?session_id=cs_test_123')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('pro/welcome')->where('is_pro', true));

        $this->assertSame(['cs_test_123'], $this->billing->syncedSessions);
    }

    public function test_welcome_without_a_paid_session_says_it_is_still_confirming(): void
    {
        $this->previewFlags();

        $this->actingAs(User::factory()->create())
            ->get('/pro/welcome')
            ->assertInertia(fn (Assert $page) => $page->where('is_pro', false));
        $this->assertSame([], $this->billing->syncedSessions);
    }

    // ──────────────────────────────────────────────
    // 6. Billing tests
    // ──────────────────────────────────────────────
    public function test_billing_shows_the_state(): void
    {
        $this->previewFlags();

        $this->actingAs(User::factory()->create())->get('/settings/billing')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('settings/billing')->where('billing.state', 'free'));
        $this->actingAs($this->proMember())->get('/settings/billing')
            ->assertInertia(fn (Assert $page) => $page->where('billing.state', 'active')->where('billing.interval', 'monthly'));
    }

    public function test_visitors_must_log_in_for_billing(): void
    {
        $this->previewFlags();

        $this->get('/settings/billing')->assertRedirect('/login');
    }

    public function test_the_portal_opens_for_customers_only(): void
    {
        $this->previewFlags();

        $this->actingAs($this->proMember())
            ->post('/settings/billing/portal', [], ['X-Inertia' => 'true'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', 'https://billing.stripe.test/portal');

        $this->actingAs(User::factory()->create())
            ->post('/settings/billing/portal')
            ->assertRedirect(route('billing.show'));
    }
}
