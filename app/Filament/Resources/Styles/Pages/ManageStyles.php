<?php

/**
 * ManageStyles
 *
 * The one styles screen: list, plus "New" and "Edit" dialogs.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. getHeaderActions() - the "New" button
 * ---------------------------------------------------------
 *
 * @see App\Filament\Resources\Styles\StyleResource
 */

namespace App\Filament\Resources\Styles\Pages;

use App\Filament\Resources\Styles\StyleResource;
use App\Models\Style;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageStyles extends ManageRecords
{
    protected static string $resource = StyleResource::class;

    // ──────────────────────────────────────────────
    // 1. getHeaderActions()
    // ──────────────────────────────────────────────
    // A new value goes to the end of the list; drag it to move it.
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->mutateDataUsing(fn (array $data): array => [...$data, 'position' => (int) Style::query()->max('position') + 1]),
        ];
    }
}
