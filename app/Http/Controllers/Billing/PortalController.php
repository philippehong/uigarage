<?php

/**
 * PortalController
 *
 * Opens the Stripe Customer Portal, where people change their card or
 * plan, read invoices and cancel (spec 009, FR-005).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke() - redirect to the portal, back to Billing afterwards
 * ---------------------------------------------------------
 *
 * @see App\Services\Billing\BillingGateway
 */

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Billing\BillingGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Stripe\Exception\ApiErrorException;
use Symfony\Component\HttpFoundation\Response;

class PortalController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    // Someone who never paid has no Stripe customer and nothing to manage,
    // so they stay on Billing, which offers Pro instead.
    public function __invoke(Request $request, BillingGateway $billing): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->stripe_id === null) {
            return to_route('billing.show');
        }

        try {
            return Inertia::location($billing->portalUrl($user, route('billing.show')));
        } catch (ApiErrorException $e) {
            Log::error('Stripe portal could not open', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            Inertia::flash('toast', ['type' => 'error', 'message' => 'Billing could not open. Please try again in a minute.']);

            return back();
        }
    }
}
