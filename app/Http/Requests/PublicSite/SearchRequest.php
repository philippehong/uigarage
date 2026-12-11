<?php

/**
 * SearchRequest
 *
 * Validates the global search dialog's two JSON calls (spec 005):
 * /search/suggest and /search/preview. Both carry the filters already
 * picked, in the same shape as /pages (?site=stripe&color=blue,green).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. authorize() - public: anyone may search
 * 2. rules()     - the typed word, the rail scope, filters, device
 * ---------------------------------------------------------
 *
 * @see App\Http\Controllers\PublicSite\SearchController
 * @see App\Services\PublicSite\BrowseFilters::slugs() - parses the filter values
 */

namespace App\Http\Requests\PublicSite;

use App\Services\PublicSite\SearchSuggestions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SearchRequest extends FormRequest
{
    // ──────────────────────────────────────────────
    // 1. authorize()
    // ──────────────────────────────────────────────
    public function authorize(): bool
    {
        return true;
    }

    // ──────────────────────────────────────────────
    // 2. rules()
    // ──────────────────────────────────────────────
    // `term` is what the person is typing now. `q` is a word they already
    // turned into a filter ("Screenshots that say pricing"). Filter values
    // may be "a,b" or a[]=a&a[]=b; BrowseFilters cleans them and drops
    // unknown slugs, so here we only bound their size.
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $filter = ['nullable', function (string $attribute, mixed $value, \Closure $fail): void {
            $parts = is_array($value) ? $value : [$value];
            foreach ($parts as $part) {
                if (! is_string($part) || mb_strlen($part) > 500) {
                    $fail('The filter is not valid.');

                    return;
                }
            }
        }];

        return [
            'term' => ['nullable', 'string', 'max:100'],
            'scope' => ['nullable', 'string', Rule::in(array_keys(SearchSuggestions::GROUPS))],
            'q' => ['nullable', 'string', 'max:100'],
            'device' => ['nullable', 'string', Rule::in(['desktop', 'tablet', 'mobile'])],
            'type' => $filter,
            'industry' => $filter,
            'style' => $filter,
            'color' => $filter,
            'font' => $filter,
            'site' => $filter,
            'section' => $filter,
            'keyword' => $filter,
        ];
    }
}
