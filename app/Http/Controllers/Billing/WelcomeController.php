<?php

/**
 * WelcomeController
 *
 * Where Stripe Checkout sends people after paying (spec 009, FR-007).
 * It syncs the new subscription first, so the page says "You have Pro"
 * even when Stripe's webhook has not arrived yet.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke() - sync the Checkout session, then show the welcome page
 * ---------------------------------------------------------
 *
 * @see resources/js/pages/pro/welcome.tsx
 */

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Billing\BillingGateway;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WelcomeController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    // `is_pro` false means the payment is still being confirmed; the page
    // then asks the person to refresh in a moment.
    public function __invoke(Request $request, BillingGateway $billing): Response
    {
        /** @var User $user */
        $user = $request->user();
        $sessionId = $request->query('session_id');

        if (is_string($sessionId) && $sessionId !== '' && ! $user->isPro()) {
            $billing->syncCheckout($user, $sessionId);
            $user->unsetRelation('subscriptions');
        }

        return Inertia::render('pro/welcome', [
            'is_pro' => $user->isPro(),
        ]);
    }
}
