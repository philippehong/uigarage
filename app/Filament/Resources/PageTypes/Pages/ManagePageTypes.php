<?php

/**
 * ManagePageTypes
 *
 * The one page types screen: list, plus "New" and "Edit" dialogs.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. getHeaderActions() - the "New" button
 * ---------------------------------------------------------
 *
 * @see App\Filament\Resources\PageTypes\PageTypeResource
 */

namespace App\Filament\Resources\PageTypes\Pages;

use App\Filament\Resources\PageTypes\PageTypeResource;
use App\Models\PageType;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePageTypes extends ManageRecords
{
    protected static string $resource = PageTypeResource::class;

    // ──────────────────────────────────────────────
    // 1. getHeaderActions()
    // ──────────────────────────────────────────────
    // A new value goes to the end of the list; drag it to move it.
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->mutateDataUsing(fn (array $data): array => [...$data, 'position' => (int) PageType::query()->max('position') + 1]),
        ];
    }
}
