<?php

/**
 * CheckoutController
 *
 * Starts Stripe Checkout for one Pro plan (spec 009, FR-004). People who
 * are already Pro go to Billing instead, so nobody pays twice.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke() - redirect to Checkout, or to Billing when already Pro
 * ---------------------------------------------------------
 *
 * @see App\Services\Billing\BillingGateway
 */

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\StartCheckoutRequest;
use App\Models\User;
use App\Services\Billing\BillingGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Stripe\Exception\ApiErrorException;
use Symfony\Component\HttpFoundation\Response;

class CheckoutController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    // Inertia::location() makes the browser do a full visit, which an
    // outside page like Stripe Checkout needs (an Inertia visit cannot
    // follow a redirect to another site).
    public function __invoke(StartCheckoutRequest $request, BillingGateway $billing): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->isPro()) {
            return to_route('billing.show');
        }

        try {
            $url = $billing->checkoutUrl(
                $user,
                $request->string('interval')->toString(),
                route('pro.welcome'),
                route('pricing'),
            );
        } catch (ApiErrorException $e) {
            Log::error('Stripe checkout could not start', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            Inertia::flash('toast', ['type' => 'error', 'message' => 'Checkout could not start. Please try again in a minute.']);

            return back();
        }

        return Inertia::location($url);
    }
}
