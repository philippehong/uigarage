<?php

/**
 * UploadMasterRequest
 *
 * Validates one full-page master PNG from the station.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. rules()  - PNG up to the size cap, CSS width matching the device
 * 2. device() - the Device from the URL
 * ---------------------------------------------------------
 *
 * @see App\Enums\Device::cssWidth() - the widths we capture at
 */

namespace App\Http\Requests\Station;

use App\Enums\Device;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UploadMasterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    // ──────────────────────────────────────────────
    // 1. rules()
    // ──────────────────────────────────────────────
    // The CSS width must be exactly the device's viewport, so every capture
    // of the library lines up (desktop is always 1440 CSS px).
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'master' => ['required', 'file', 'mimetypes:image/png', 'max:'.config('uigarage.station.max_master_kilobytes')],
            'css_width' => ['required', 'integer', Rule::in([$this->device()->cssWidth()])],
            'density' => ['required', 'integer', 'between:1,3'],
            'browser_version' => ['nullable', 'string', 'max:64'],
        ];
    }

    // ──────────────────────────────────────────────
    // 2. device()
    // ──────────────────────────────────────────────
    public function device(): Device
    {
        return Device::from((string) $this->route('device'));
    }
}
