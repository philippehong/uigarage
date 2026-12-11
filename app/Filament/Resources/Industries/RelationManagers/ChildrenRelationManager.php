<?php

/**
 * ChildrenRelationManager
 *
 * The industries inside one group: add, rename, move to another group,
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

namespace App\Filament\Resources\Industries\RelationManagers;

use App\Filament\Support\TaxonomyFields;
use App\Filament\Support\TaxonomyTable;
use App\Models\Industry;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class ChildrenRelationManager extends RelationManager
{
    protected static string $relationship = 'children';

    protected static ?string $title = 'Industries';

    // ──────────────────────────────────────────────
    // 1. form()
    // ──────────────────────────────────────────────
    // Changing the group moves the value to another group's list. Its slug
    // and every tag stay the same.
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            ...TaxonomyFields::nameAndSlug('industries'),
            Select::make('parent_id')
                ->label('Group')
                ->options(fn () => Industry::query()->whereNull('parent_id')->orderBy('name')->pluck('name', 'id')->all())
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
                        'position' => (int) Industry::query()->where('parent_id', $data['parent_id'] ?? $this->getOwnerRecord()->getKey())->max('position') + 1,
                    ]),
            ]);
    }
}
