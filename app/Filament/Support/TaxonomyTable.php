<?php

/**
 * TaxonomyTable
 *
 * The list every category screen shares: drag to reorder, name, slug, how
 * many places use the value, and Edit / Delete on each row.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. configure() - columns, reordering and row actions
 * 2. usedBy()    - the "Used by" column, counted by TermDeleter
 * ---------------------------------------------------------
 *
 * @see App\Filament\Actions\DeleteTermAction - the Delete row action
 */

namespace App\Filament\Support;

use App\Filament\Actions\DeleteTermAction;
use App\Services\Taxonomy\TermDeleter;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class TaxonomyTable
{
    // ──────────────────────────────────────────────
    // 1. configure()
    // ──────────────────────────────────────────────
    // Lists are short (tens of values), so the "Used by" count is read per
    // row instead of with one big grouped query. $extraColumns go between
    // the slug and the count. Group lists hide the count: their own
    // column already says how many values they hold.
    /** @param array<int, mixed> $extraColumns */
    public static function configure(Table $table, array $extraColumns = [], bool $reorderable = true, bool $deletable = true, bool $showUsage = true): Table
    {
        $table = $table
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('slug')->color('gray')->searchable(),
                ...$extraColumns,
                ...($showUsage ? [self::usedBy()] : []),
            ])
            ->defaultSort($reorderable ? 'position' : 'name')
            ->paginated([25, 50, 100, 'all'])
            ->recordActions($deletable ? [EditAction::make(), DeleteTermAction::make()] : [EditAction::make()]);

        return $reorderable ? $table->reorderable('position') : $table;
    }

    // ──────────────────────────────────────────────
    // 2. usedBy()
    // ──────────────────────────────────────────────
    public static function usedBy(): TextColumn
    {
        return TextColumn::make('used_by')
            ->label('Used by')
            ->state(fn (Model $record): int => app(TermDeleter::class)->usageCount($record));
    }
}
