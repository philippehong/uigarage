<?php

/**
 * TypesRelationManager
 *
 * The types inside one group: add, rename, move to another group,
 * drag to reorder, delete (with a replacement for whatever uses it).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. form()  - name, slug (locked after saving), group
 * 2. table() - shared category list with a "New" button
 * ---------------------------------------------------------
 *
 * @see App\Filament\Support\TaxonomyTable
 * @see App\Services\Taxonomy\TermDeleter
 */

namespace App\Filament\Resources\SectionTypeGroups\RelationManagers;

use App\Filament\Support\TaxonomyFields;
use App\Filament\Support\TaxonomyTable;
use App\Models\SectionType;
use App\Models\SectionTypeGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class TypesRelationManager extends RelationManager
{
    protected static string $relationship = 'types';

    protected static ?string $title = 'Section types';

    // ──────────────────────────────────────────────
    // 1. form()
    // ──────────────────────────────────────────────
    // Changing the group moves the value to another group's list. Its slug
    // and every tag stay the same.
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            ...TaxonomyFields::nameAndSlug('section_types'),
            Select::make('section_type_group_id')
                ->label('Group')
                ->options(fn () => SectionTypeGroup::query()->orderBy('position')->pluck('name', 'id')->all())
                ->default(fn () => $this->getOwnerRecord()->getKey())
                ->required(),
        ])->columns(1);
    }

    // ──────────────────────────────────────────────
    // 2. table()
    // ──────────────────────────────────────────────
    public function table(Table $table): Table
    {
        return TaxonomyTable::configure($table)
            ->recordTitleAttribute('name')
            ->headerActions([
                CreateAction::make()
                    ->mutateDataUsing(fn (array $data): array => [
                        ...$data,
                        'position' => (int) SectionType::query()->where('section_type_group_id', $data['section_type_group_id'] ?? $this->getOwnerRecord()->getKey())->max('position') + 1,
                    ]),
            ]);
    }
}
