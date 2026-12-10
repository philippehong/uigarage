<?php

/**
 * PageFailureRequest
 *
 * Validates a failure report: a step and a reason from the fixed lists,
 * plus an optional message for the admin.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. rules() - step, reason (enums), message
 * ---------------------------------------------------------
 */

namespace App\Http\Requests\Station;

use App\Enums\CaptureStep;
use App\Enums\FailureReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PageFailureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    // ──────────────────────────────────────────────
    // 1. rules()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'step' => ['required', Rule::enum(CaptureStep::class)],
            'reason' => ['required', Rule::enum(FailureReason::class)],
            'message' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
