<?php

/**
 * UploadIconRequest
 *
 * Validates the site icon the station sends with a capture (spec 004):
 * a small square PNG. The station makes it 256x256; anything far larger
 * or not a PNG is refused.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. rules() - a PNG of at most 512 KB and 512 x 512 px
 * ---------------------------------------------------------
 */

namespace App\Http\Requests\Station;

use Illuminate\Foundation\Http\FormRequest;

class UploadIconRequest extends FormRequest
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
            'icon' => ['required', 'file', 'mimetypes:image/png', 'max:512', 'dimensions:max_width=512,max_height=512'],
        ];
    }
}
