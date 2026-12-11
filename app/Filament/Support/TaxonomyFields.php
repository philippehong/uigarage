<?php

/**
 * TaxonomyFields
 *
 * The Name and Slug fields every category form shares. The slug is filled
 * from the name while a value is new and locked once it is saved, because
 * it is part of public URLs (/pages/pricing, ?industry=payments) and the
 * station sends it with every capture.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. nameAndSlug() - the two fields, with the slug lock
 * ---------------------------------------------------------
 *
 * @see Database\Seeders\TaxonomySeeder::slugFor() - same slug rule as the seeder
 */

namespace App\Filament\Support;

use Database\Seeders\TaxonomySeeder;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

class TaxonomyFields
{
    // ──────────────────────────────────────────────
    // 1. nameAndSlug()
    // ──────────────────────────────────────────────
    // $table is the category's table, for the "slug is free" check. A
    // locked field is still validated by Filament, so uniqueness ignores the
    // record being edited.
    /** @return array<int, TextInput> */
    public static function nameAndSlug(string $table): array
    {
        return [
            TextInput::make('name')
                ->required()
                ->maxLength(100)
                ->live(onBlur: true)
                ->afterStateUpdated(function (string $operation, ?string $state, Get $get, Set $set, ?string $old): void {
                    // Only while creating, and only when the editor has not
                    // typed their own slug (it still matches the old name).
                    if ($operation !== 'create') {
                        return;
                    }
                    if (blank($get('slug')) || $get('slug') === TaxonomySeeder::slugFor((string) $old)) {
                        $set('slug', TaxonomySeeder::slugFor((string) $state));
                    }
                }),
            TextInput::make('slug')
                ->required()
                ->maxLength(100)
                ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                ->validationMessages(['regex' => 'Use lowercase letters, numbers and hyphens only.'])
                ->unique($table, 'slug', ignoreRecord: true)
                ->disabledOn('edit')
                ->dehydrated(fn (string $operation) => $operation === 'create')
                ->helperText(fn (string $operation) => $operation === 'create'
                    ? 'Used in public links. It cannot be changed after saving.'
                    : 'Locked: public links and the capture station use it. Rename the value instead.'),
        ];
    }
}
