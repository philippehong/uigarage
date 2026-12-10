<?php

/**
 * StationsTable
 *
 * Station list with last-seen time and a Revoke action.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. configure() - columns and the revoke action
 * ---------------------------------------------------------
 */

namespace App\Filament\Resources\Stations\Tables;

use App\Models\Station;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class StationsTable
{
    // ──────────────────────────────────────────────
    // 1. configure()
    // ──────────────────────────────────────────────
    // Revoking is instant: the next API call from that machine gets 401.
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('last_seen_at')->label('Last seen')->since()->placeholder('Never'),
                TextColumn::make('revoked_at')
                    ->label('Status')
                    ->badge()
                    ->state(fn (Station $record) => $record->isRevoked() ? 'Revoked' : 'Active')
                    ->color(fn (Station $record) => $record->isRevoked() ? 'danger' : 'success'),
                TextColumn::make('created_at')->label('Created')->since(),
            ])
            ->recordActions([
                Action::make('revoke')
                    ->label('Revoke')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('This station will stop working at its next request.')
                    ->visible(fn (Station $record) => ! $record->isRevoked())
                    ->action(fn (Station $record) => $record->forceFill(['revoked_at' => now()])->save()),
            ]);
    }
}
