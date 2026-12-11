<?php

/**
 * BillingGateway
 *
 * The three things UI Garage asks the payment provider for. Controllers
 * depend on this, so tests swap in a fake and never call Stripe.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. checkoutUrl()  - a hosted Checkout page for one Pro plan
 * 2. portalUrl()    - the hosted billing portal (card, plan, invoices, cancel)
 * 3. syncCheckout() - copy a finished Checkout into our subscriptions table
 * ---------------------------------------------------------
 *
 * @see App\Services\Billing\StripeBillingGateway - the real one
 */

namespace App\Services\Billing;

use App\Models\User;

interface BillingGateway
{
    public function checkoutUrl(User $user, string $interval, string $successUrl, string $cancelUrl): string;

    public function portalUrl(User $user, string $returnUrl): string;

    public function syncCheckout(User $user, string $sessionId): void;
}
