<?php

/**
 * ListIndustries
 *
 * The list of industry groups, with a "New group" dialog.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. getHeaderActions() - "New group", added at the end of the list
 * ---------------------------------------------------------
 *
 * @see App\Filament\Resources\Industries\IndustryResource
 */

namespace App\Filament\Resources\Industries\Pages;

use App\Filament\Resources\Industries\IndustryResource;
use App\Models\Industry;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListIndustries extends ListRecords
{
    protected static string $resource = IndustryResource::class;

    // ──────────────────────────────────────────────
    // 1. getHeaderActions()
    // ──────────────────────────────────────────────
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('New group')
                ->mutateDataUsing(fn (array $data): array => [...$data, 'position' => (int) Industry::query()->max('position') + 1]),
        ];
    }
}
