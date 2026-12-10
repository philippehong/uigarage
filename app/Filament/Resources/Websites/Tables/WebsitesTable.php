<?php

/**
 * WebsitesTable
 *
 * The website list: name, domain, status, page count. Newest first so an
 * editor sees what they just added.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. configure() - columns, status filter, edit action
 * ---------------------------------------------------------
 */

namespace App\Filament\Resources\Websites\Tables;

use App\Enums\WebsiteStatus;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class WebsitesTable
{
    // ──────────────────────────────────────────────
    // 1. configure()
    // ──────────────────────────────────────────────
    // No bulk delete: removing a website removes its captures, so it stays
    // a deliberate, one-at-a-time action for later.
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('domain')->searchable(),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (WebsiteStatus $state) => $state->label())
                    ->color(fn (WebsiteStatus $state) => $state->color()),
                TextColumn::make('pages_count')->counts('pages')->label('Pages'),
                TextColumn::make('created_at')->label('Added')->since()->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->options(
                    collect(WebsiteStatus::cases())->mapWithKeys(fn (WebsiteStatus $status) => [$status->value => $status->label()])->all(),
                ),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
