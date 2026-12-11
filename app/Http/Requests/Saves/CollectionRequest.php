<?php

/**
 * CollectionRequest
 *
 * Validates a collection name on create and rename (spec 009, FR-014):
 * 1 to 60 characters, unique among the person's own collections, and no
 * more than 200 collections each. Create can also carry a first item.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. prepareForValidation() - trim the name
 * 2. rules()                - name, optional first item
 * 3. after()                - the 200 collection cap; the first item must be saveable
 * 4. firstItem()            - the resolved first item, if any
 * ---------------------------------------------------------
 *
 * @see App\Http\Controllers\Saves\CollectionController
 */

namespace App\Http\Requests\Saves;

use App\Models\Collection;
use App\Models\User;
use App\Services\Saves\SaveableItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CollectionRequest extends FormRequest
{
    /** @var array{page_id: int, section_id: int|null, item_key: string}|null */
    private ?array $firstItem = null;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    // ──────────────────────────────────────────────
    // 1. prepareForValidation()
    // ──────────────────────────────────────────────
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    // ──────────────────────────────────────────────
    // 2. rules()
    // ──────────────────────────────────────────────
    // On rename, the collection being renamed may keep its own name.
    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();
        $current = $this->route('collection');
        $unique = Rule::unique('collections', 'name')->where('user_id', $user->id);

        if ($current instanceof Collection) {
            $unique->ignore($current->id);
        }

        return [
            'name' => ['required', 'string', 'min:1', 'max:'.Collection::MAX_NAME, $unique],
            'item' => ['sometimes', 'array'],
            'item.type' => ['required_with:item', 'string', Rule::in(['page', 'section'])],
            'item.id' => ['required_with:item', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['name.unique' => 'You already have a collection with this name.'];
    }

    // ──────────────────────────────────────────────
    // 3. after()
    // ──────────────────────────────────────────────
    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            /** @var User $user */
            $user = $this->user();

            if ($this->isMethod('post') && $user->collections()->count() >= Collection::MAX_PER_USER) {
                $validator->errors()->add('name', 'You have reached '.Collection::MAX_PER_USER.' collections. Delete one first.');
            }

            if ($this->has('item') && $validator->errors()->isEmpty()) {
                $this->firstItem = SaveableItem::resolve((string) $this->input('item.type'), (int) $this->input('item.id'));

                if ($this->firstItem === null) {
                    $validator->errors()->add('item', 'This page or section cannot be saved.');
                }
            }
        }];
    }

    // ──────────────────────────────────────────────
    // 4. firstItem()
    // ──────────────────────────────────────────────
    /** @return array{page_id: int, section_id: int|null, item_key: string}|null */
    public function firstItem(): ?array
    {
        return $this->firstItem;
    }
}
