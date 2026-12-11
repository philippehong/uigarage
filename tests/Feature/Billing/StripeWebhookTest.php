<?php

/**
 * StripeWebhookTest
 *
 * Stripe webhooks keep Pro current (spec 009, FR-006): a new
 * subscription makes the customer Pro, a deleted one ends it, and an
 * unsigned request is refused once a webhook secret is set.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. payload()           - a customer.subscription.* event
 * 2. Subscription tests  - created, then deleted
 * 3. Signature test      - refused without a valid signature
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Billing;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StripeWebhookTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. payload()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    private function payload(string $type, string $status): array
    {
        return [
            'id' => 'evt_test',
            'type' => $type,
            'data' => ['object' => [
                'id' => 'sub_webhook',
                'customer' => 'cus_webhook',
                'status' => $status,
                'metadata' => ['type' => 'pro'],
                'cancel_at_period_end' => false,
                'items' => ['data' => [[
                    'id' => 'si_1',
                    'quantity' => 1,
                    'price' => ['id' => 'price_yearly', 'product' => 'prod_pro'],
                ]]],
            ]],
        ];
    }

    // ──────────────────────────────────────────────
    // 2. Subscription tests
    // ──────────────────────────────────────────────
    public function test_a_new_subscription_makes_the_customer_pro_and_deleting_it_ends_pro(): void
    {
        config(['cashier.webhook.secret' => null]);
        $user = User::factory()->create(['stripe_id' => 'cus_webhook']);

        $this->postJson('/stripe/webhook', $this->payload('customer.subscription.created', 'active'))->assertOk();
        $this->assertTrue($user->fresh()?->isPro());

        $this->postJson('/stripe/webhook', $this->payload('customer.subscription.deleted', 'canceled'))->assertOk();
        $this->assertFalse($user->fresh()?->isPro());
    }

    // ──────────────────────────────────────────────
    // 3. Signature test
    // ──────────────────────────────────────────────
    public function test_unsigned_webhooks_are_refused_when_a_secret_is_set(): void
    {
        config(['cashier.webhook.secret' => 'whsec_test']);
        $user = User::factory()->create(['stripe_id' => 'cus_webhook']);

        $this->postJson('/stripe/webhook', $this->payload('customer.subscription.created', 'active'))->assertForbidden();
        $this->assertFalse($user->fresh()?->isPro());
    }
}
