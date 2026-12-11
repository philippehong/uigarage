<?php

/**
 * ManageKeywords
 *
 * The one keyword screen: list, plus "New" and "Edit" dialogs.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. getHeaderActions() - the "New" button
 * ---------------------------------------------------------
 *
 * @see App\Filament\Resources\Keywords\KeywordResource
 */

namespace App\Filament\Resources\Keywords\Pages;

use App\Filament\Resources\Keywords\KeywordResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageKeywords extends ManageRecords
{
    protected static string $resource = KeywordResource::class;

    // ──────────────────────────────────────────────
    // 1. getHeaderActions()
    // ──────────────────────────────────────────────
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
