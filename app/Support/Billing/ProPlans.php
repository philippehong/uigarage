<?php

/**
 * ProPlans
 *
 * The two Pro plans (monthly, yearly) read from config/billing.php, so
 * controllers never hard-code a Stripe price id or an amount.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. INTERVALS      - the plan keys people can pick
 * 2. subscription() - the Cashier subscription type ("pro")
 * 3. priceId()      - Stripe price id for a plan
 * 4. intervalFor()  - which plan a Stripe price id belongs to
 * 5. forDisplay()   - amounts for the pricing page
 * ---------------------------------------------------------
 *
 * @see config/billing.php
 */

namespace App\Support\Billing;

use RuntimeException;

class ProPlans
{
    // ──────────────────────────────────────────────
    // 1. INTERVALS
    // ──────────────────────────────────────────────
    public const INTERVALS = ['monthly', 'yearly'];

    // ──────────────────────────────────────────────
    // 2. subscription()
    // ──────────────────────────────────────────────
    public static function subscription(): string
    {
        return (string) config('billing.subscription', 'pro');
    }

    // ──────────────────────────────────────────────
    // 3. priceId()
    // ──────────────────────────────────────────────
    // A missing id means the .env was not filled in. Failing loudly here
    // beats sending someone to a Stripe error page.
    public static function priceId(string $interval): string
    {
        $priceId = config("billing.plans.{$interval}.price_id");

        if (! is_string($priceId) || $priceId === '') {
            throw new RuntimeException("No Stripe price id set for the {$interval} Pro plan.");
        }

        return $priceId;
    }

    // ──────────────────────────────────────────────
    // 4. intervalFor()
    // ──────────────────────────────────────────────
    public static function intervalFor(?string $priceId): ?string
    {
        foreach (self::INTERVALS as $interval) {
            if ($priceId !== null && config("billing.plans.{$interval}.price_id") === $priceId) {
                return $interval;
            }
        }

        return null;
    }

    // ──────────────────────────────────────────────
    // 5. forDisplay()
    // ──────────────────────────────────────────────
    // Yearly also gets its monthly equivalent and the saving against
    // twelve monthly payments, both shown on the pricing page.
    /** @return array{monthly: int, yearly: int, yearly_per_month: string, yearly_saving_percent: int} */
    public static function forDisplay(): array
    {
        $monthly = (int) config('billing.plans.monthly.amount');
        $yearly = (int) config('billing.plans.yearly.amount');

        return [
            'monthly' => $monthly,
            'yearly' => $yearly,
            'yearly_per_month' => number_format($yearly / 12, 2),
            'yearly_saving_percent' => $monthly > 0 ? (int) round(100 - ($yearly / ($monthly * 12)) * 100) : 0,
        ];
    }
}
