<?php

/**
 * RegisterPageRequest
 *
 * Validates a page URL the station discovered on a website.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. rules()          - a URL on the website's own host, no query string
 * 2. after()          - host check against the website domain
 * 3. normalisedPath() - "/pricing/" becomes "/pricing"
 * ---------------------------------------------------------
 */

namespace App\Http\Requests\Station;

use App\Models\Website;
use App\Support\DomainNormaliser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class RegisterPageRequest extends FormRequest
{
    // The station middleware already signed the caller in.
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
            'url' => ['required', 'string', 'max:2048', 'url:http,https'],
        ];
    }

    // ──────────────────────────────────────────────
    // 2. after()
    // ──────────────────────────────────────────────
    // A page must belong to the website ("www." is ignored) and must not
    // carry a query string, because the tech spec skips those URLs.
    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var Website $website */
            $website = $this->route('website');
            $url = (string) $this->input('url');

            if (DomainNormaliser::normalise($url) !== $website->domain) {
                $validator->errors()->add('url', 'The URL must be on '.$website->domain.'.');
            }

            if (parse_url($url, PHP_URL_QUERY) !== null) {
                $validator->errors()->add('url', 'The URL must not have a query string.');
            }
        }];
    }

    // ──────────────────────────────────────────────
    // 3. normalisedPath()
    // ──────────────────────────────────────────────
    public function normalisedPath(): string
    {
        $path = (string) (parse_url((string) $this->input('url'), PHP_URL_PATH) ?? '/');
        $path = '/'.trim($path, '/');

        return $path;
    }
}
