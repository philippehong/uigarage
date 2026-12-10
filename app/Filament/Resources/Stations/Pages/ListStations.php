<?php

/**
 * ListStations
 *
 * Station list with a "New station" action that shows the token once.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. getHeaderActions() - New station: ask a name, show the token once
 * ---------------------------------------------------------
 *
 * @see App\Models\Station::issueToken()
 */

namespace App\Filament\Resources\Stations\Pages;

use App\Filament\Resources\Stations\StationResource;
use App\Models\Station;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListStations extends ListRecords
{
    protected static string $resource = StationResource::class;

    // ──────────────────────────────────────────────
    // 1. getHeaderActions()
    // ──────────────────────────────────────────────
    // The token stays on screen until closed, because it cannot be shown
    // again: only its hash is stored.
    protected function getHeaderActions(): array
    {
        return [
            Action::make('newStation')
                ->label('New station')
                ->schema([
                    TextInput::make('name')->label('Name')->placeholder('Mac mini at home')->required()->maxLength(100),
                ])
                ->action(function (array $data): void {
                    [, $token] = Station::issueToken((string) $data['name']);

                    Notification::make()
                        ->title('Station created')
                        ->body("Copy this token into the station .env as STATION_TOKEN. It is shown only once:\n\n{$token}")
                        ->success()
                        ->persistent()
                        ->send();
                }),
        ];
    }
}
