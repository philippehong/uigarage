<?php

/**
 * StripeBillingGateway
 *
 * BillingGateway on Stripe through Laravel Cashier: Checkout to buy,
 * Customer Portal for every change, and a sync after Checkout so Pro
 * shows on the welcome page even when the webhook is a few seconds late.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. checkoutUrl()  - Checkout session for the chosen plan
 * 2. portalUrl()    - Customer Portal session
 * 3. syncCheckout() - read the session's subscription and store it
 * 4. storeSubscription() - same fields Cashier's webhook writes
 * ---------------------------------------------------------
 *
 * @see App\Support\Billing\ProPlans
 * @see specs/009-pro-paywall/research.md sections 1 and 3
 */

namespace App\Services\Billing;

use App\Models\User;
use App\Support\Billing\ProPlans;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Subscription;
use Stripe\Exception\ApiErrorException;
use Stripe\Subscription as StripeSubscription;

class StripeBillingGateway implements BillingGateway
{
    // ──────────────────────────────────────────────
    // 1. checkoutUrl()
    // ──────────────────────────────────────────────
    // Cashier puts the subscription type in Stripe's metadata, which is how
    // the webhook later files it under "pro". The session id placeholder is
    // filled in by Stripe so the welcome page can sync right away.
    public function checkoutUrl(User $user, string $interval, string $successUrl, string $cancelUrl): string
    {
        $checkout = $user->newSubscription(ProPlans::subscription(), ProPlans::priceId($interval))
            ->checkout([
                'success_url' => $successUrl.'?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => $cancelUrl,
            ]);

        return (string) $checkout->asStripeCheckoutSession()->url;
    }

    // ──────────────────────────────────────────────
    // 2. portalUrl()
    // ──────────────────────────────────────────────
    public function portalUrl(User $user, string $returnUrl): string
    {
        return $user->billingPortalUrl($returnUrl);
    }

    // ──────────────────────────────────────────────
    // 3. syncCheckout()
    // ──────────────────────────────────────────────
    // Only a session that belongs to this person's Stripe customer is used,
    // so a session id pasted from someone else changes nothing. Stripe
    // errors are logged and swallowed: the webhook will catch up.
    public function syncCheckout(User $user, string $sessionId): void
    {
        if ($user->stripe_id === null) {
            return;
        }

        try {
            $session = Cashier::stripe()->checkout->sessions->retrieve($sessionId);

            if ($session->customer !== $user->stripe_id || ! is_string($session->subscription)) {
                return;
            }

            $this->storeSubscription($user, Cashier::stripe()->subscriptions->retrieve($session->subscription));
        } catch (ApiErrorException $e) {
            Log::warning('Stripe checkout sync failed', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    // ──────────────────────────────────────────────
    // 4. storeSubscription()
    // ──────────────────────────────────────────────
    // updateOrCreate on Stripe's id, so a webhook that lands first or later
    // updates the same row instead of making a second one.
    private function storeSubscription(User $user, StripeSubscription $stripeSubscription): void
    {
        $items = $stripeSubscription->items->data;
        $firstItem = $items[0] ?? null;

        $subscription = Subscription::query()->updateOrCreate(
            ['stripe_id' => $stripeSubscription->id],
            [
                'user_id' => $user->id,
                'type' => ProPlans::subscription(),
                'stripe_status' => $stripeSubscription->status,
                'stripe_price' => count($items) === 1 ? $firstItem?->price->id : null,
                'quantity' => count($items) === 1 ? $firstItem?->quantity : null,
                'ends_at' => null,
            ],
        );

        foreach ($items as $item) {
            $subscription->items()->updateOrCreate(
                ['stripe_id' => $item->id],
                [
                    'stripe_product' => $item->price->product,
                    'stripe_price' => $item->price->id,
                    'quantity' => $item->quantity,
                ],
            );
        }
    }
}
