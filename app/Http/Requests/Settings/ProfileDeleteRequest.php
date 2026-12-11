<?php

/**
 * ProfileDeleteRequest
 *
 * Checks a "Delete account" request: the right password, and no Pro plan
 * that still renews (spec 009). Deleting the account does not cancel the
 * Stripe subscription, so a renewing plan would keep charging someone who
 * can no longer sign in.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. rules() - current password
 * 2. after() - refuse while Pro still renews
 * ---------------------------------------------------------
 *
 * @see App\Http\Controllers\Settings\ProfileController::destroy()
 */

namespace App\Http\Requests\Settings;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ProfileDeleteRequest extends FormRequest
{
    use PasswordValidationRules;

    // ──────────────────────────────────────────────
    // 1. rules()
    // ──────────────────────────────────────────────
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'password' => $this->currentPasswordRules(),
        ];
    }

    // ──────────────────────────────────────────────
    // 2. after()
    // ──────────────────────────────────────────────
    // A cancelled plan that runs until its end date is fine: Stripe will
    // not charge again. The error sits on `password` because that is the
    // only field the dialog shows.
    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $user = $this->user();
                $subscription = $user instanceof User ? $user->subscription('pro') : null;

                if ($subscription !== null && $subscription->valid() && ! $subscription->canceled()) {
                    $validator->errors()->add('password', 'Cancel Pro in Billing first. You can delete your account after that.');
                }
            },
        ];
    }
}
