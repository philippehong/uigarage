<?php

/**
 * StationResource
 *
 * Admin-only list of capture stations (Mac minis), where tokens are made
 * and revoked.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings     - model, icon, navigation
 * 2. canAccess()  - admins only, editors never see tokens
 * 3. table()      - delegated to Tables/StationsTable
 * 4. getPages()   - list only; the token is made from a header action
 * ---------------------------------------------------------
 *
 * @see App\Models\Station::issueToken()
 */

namespace App\Filament\Resources\Stations;

use App\Enums\UserRole;
use App\Filament\Resources\Stations\Pages\ListStations;
use App\Filament\Resources\Stations\Tables\StationsTable;
use App\Models\Station;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class StationResource extends Resource
{
    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    protected static ?string $model = Station::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedServer;

    protected static ?int $navigationSort = 9;

    // ──────────────────────────────────────────────
    // 2. canAccess()
    // ──────────────────────────────────────────────
    // A station token can write to the library, so only admins handle them.
    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->role === UserRole::Admin;
    }

    // ──────────────────────────────────────────────
    // 3. table()
    // ──────────────────────────────────────────────
    public static function table(Table $table): Table
    {
        return StationsTable::configure($table);
    }

    // ──────────────────────────────────────────────
    // 4. getPages()
    // ──────────────────────────────────────────────
    public static function getPages(): array
    {
        return [
            'index' => ListStations::route('/'),
        ];
    }
}
