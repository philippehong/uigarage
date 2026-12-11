<?php

use App\Support\Billing\ProPlans;

/**
 * Billing settings (spec 009, US1)
 *
 * The two Pro prices. Stripe owns the real amounts; the display amounts
 * here only label the pricing page, so keep them in step with Stripe.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. subscription - the Cashier subscription type every Pro plan uses
 * 2. plans        - monthly and yearly: Stripe price id + display amount
 * ---------------------------------------------------------
 *
 * @see ProPlans - reads this file
 */

return [

    // ──────────────────────────────────────────────
    // 1. Subscription type
    // ──────────────────────────────────────────────
    // Cashier stores it in subscriptions.type and Checkout copies it into
    // Stripe's metadata, so webhooks file new subscriptions under it.
    'subscription' => 'pro',

    // ──────────────────────────────────────────────
    // 2. Plans
    // ──────────────────────────────────────────────
    // Price ids come from the Stripe dashboard (test ids locally, live ids
    // in production). Amounts are whole US dollars.
    'plans' => [
        'monthly' => [
            'price_id' => env('STRIPE_PRICE_PRO_MONTHLY'),
            'amount' => 10,
        ],
        'yearly' => [
            'price_id' => env('STRIPE_PRICE_PRO_YEARLY'),
            'amount' => 50,
        ],
    ],

];
