<?php

/**
 * BillingStatus
 *
 * Turns a person's role and Pro subscription into the one state the
 * Billing page shows (free, active, cancelling, past due, staff) and the
 * plan label for the top bar.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. for()  - billing page props
 * 2. plan() - "staff", "pro" or "free" for shared props
 * ---------------------------------------------------------
 *
 * @see resources/js/pages/settings/billing.tsx
 * @see specs/009-pro-paywall/spec.md FR-005
 */

namespace App\Services\Billing;

use App\Models\User;
use App\Support\Billing\ProPlans;

class BillingStatus
{
    // ──────────────────────────────────────────────
    // 1. for()
    // ──────────────────────────────────────────────
    // Stripe stores renewal dates; we only store when a cancelled plan
    // ends. So "active" shows the plan and sends people to the portal for
    // dates and invoices, and "cancelling" shows the end date we know.
    /** @return array{state: string, interval: string|null, ends_at: string|null} */
    public static function for(User $user): array
    {
        if ($user->role->canUseAdmin()) {
            return ['state' => 'staff', 'interval' => null, 'ends_at' => null];
        }

        $subscription = $user->subscription(ProPlans::subscription());

        if ($subscription === null || ! $subscription->valid()) {
            return ['state' => 'free', 'interval' => null, 'ends_at' => null];
        }

        $interval = ProPlans::intervalFor($subscription->stripe_price);

        if ($subscription->pastDue()) {
            return ['state' => 'past_due', 'interval' => $interval, 'ends_at' => null];
        }

        if ($subscription->onGracePeriod()) {
            return ['state' => 'cancelling', 'interval' => $interval, 'ends_at' => $subscription->ends_at?->toDateString()];
        }

        return ['state' => 'active', 'interval' => $interval, 'ends_at' => null];
    }

    // ──────────────────────────────────────────────
    // 2. plan()
    // ──────────────────────────────────────────────
    public static function plan(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        if ($user->role->canUseAdmin()) {
            return 'staff';
        }

        return $user->isPro() ? 'pro' : 'free';
    }
}
