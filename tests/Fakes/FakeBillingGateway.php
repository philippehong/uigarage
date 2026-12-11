<?php

/**
 * FakeBillingGateway
 *
 * Stands in for Stripe in tests: returns fixed URLs and records what was
 * asked, so no test ever calls the Stripe API.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Recorded calls
 * 2. checkoutUrl() / portalUrl()
 * 3. syncCheckout() - optionally makes the user Pro, like a paid session
 * ---------------------------------------------------------
 *
 * @see App\Services\Billing\BillingGateway
 */

namespace Tests\Fakes;

use App\Models\User;
use App\Services\Billing\BillingGateway;

class FakeBillingGateway implements BillingGateway
{
    // ──────────────────────────────────────────────
    // 1. Recorded calls
    // ──────────────────────────────────────────────
    /** @var list<array{user_id: int, interval: string, success: string, cancel: string}> */
    public array $checkouts = [];

    /** @var list<string> */
    public array $syncedSessions = [];

    public bool $syncMakesPro = false;

    // ──────────────────────────────────────────────
    // 2. checkoutUrl() / portalUrl()
    // ──────────────────────────────────────────────
    public function checkoutUrl(User $user, string $interval, string $successUrl, string $cancelUrl): string
    {
        $this->checkouts[] = ['user_id' => $user->id, 'interval' => $interval, 'success' => $successUrl, 'cancel' => $cancelUrl];

        return 'https://checkout.stripe.test/session';
    }

    public function portalUrl(User $user, string $returnUrl): string
    {
        return 'https://billing.stripe.test/portal';
    }

    // ──────────────────────────────────────────────
    // 3. syncCheckout()
    // ──────────────────────────────────────────────
    public function syncCheckout(User $user, string $sessionId): void
    {
        $this->syncedSessions[] = $sessionId;

        if ($this->syncMakesPro) {
            $user->subscriptions()->create([
                'type' => 'pro',
                'stripe_id' => 'sub_synced',
                'stripe_status' => 'active',
                'stripe_price' => 'price_yearly',
            ]);
        }
    }
}
