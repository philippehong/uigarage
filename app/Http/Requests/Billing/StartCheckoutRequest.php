<?php

/**
 * StartCheckoutRequest
 *
 * Validates the plan picked on the pricing page before Checkout starts.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. authorize() - any signed-in person (routes add auth + verified)
 * 2. rules()     - interval must be monthly or yearly
 * ---------------------------------------------------------
 *
 * @see App\Http\Controllers\Billing\CheckoutController
 */

namespace App\Http\Requests\Billing;

use App\Support\Billing\ProPlans;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StartCheckoutRequest extends FormRequest
{
    // ──────────────────────────────────────────────
    // 1. authorize()
    // ──────────────────────────────────────────────
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    // ──────────────────────────────────────────────
    // 2. rules()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'interval' => ['required', 'string', Rule::in(ProPlans::INTERVALS)],
        ];
    }
}
