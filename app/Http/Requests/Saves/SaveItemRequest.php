<?php

/**
 * SaveItemRequest
 *
 * Validates the page or section to add to, or remove from, a collection
 * (spec 009, FR-014). Only published pages and visible sections on them
 * can be saved, so nothing unreviewed ends up in a collection.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. rules()        - type page|section, id
 * 2. after()        - the item must exist and be public
 * 3. itemColumns()  - page_id, section_id and item_key for storing
 * ---------------------------------------------------------
 *
 * @see App\Http\Controllers\Saves\CollectionItemController
 */

namespace App\Http\Requests\Saves;

use App\Services\Saves\SaveableItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveItemRequest extends FormRequest
{
    /** @var array{page_id: int, section_id: int|null, item_key: string}|null */
    private ?array $resolved = null;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    // ──────────────────────────────────────────────
    // 1. rules()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(['page', 'section'])],
            'id' => ['required', 'integer', 'min:1'],
        ];
    }

    // ──────────────────────────────────────────────
    // 2. after()
    // ──────────────────────────────────────────────
    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $this->resolved = SaveableItem::resolve((string) $this->input('type'), (int) $this->input('id'));

            if ($this->resolved === null) {
                $validator->errors()->add('id', 'This page or section cannot be saved.');
            }
        }];
    }

    // ──────────────────────────────────────────────
    // 3. itemColumns()
    // ──────────────────────────────────────────────
    /** @return array{page_id: int, section_id: int|null, item_key: string} */
    public function itemColumns(): array
    {
        return $this->resolved ?? throw new \LogicException('itemColumns() called before validation.');
    }
}
