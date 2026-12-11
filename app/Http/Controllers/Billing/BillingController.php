<?php

/**
 * BillingController
 *
 * Account > Billing (spec 009, FR-005): shows the person's Pro state.
 * Every change happens in the Stripe Customer Portal.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke() - billing state and plan amounts
 * ---------------------------------------------------------
 *
 * @see App\Services\Billing\BillingStatus
 * @see resources/js/pages/settings/billing.tsx
 */

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Billing\BillingStatus;
use App\Support\Billing\ProPlans;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BillingController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('settings/billing', [
            'billing' => BillingStatus::for($user),
            'prices' => ProPlans::forDisplay(),
        ]);
    }
}
