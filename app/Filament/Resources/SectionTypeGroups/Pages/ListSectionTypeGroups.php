<?php

/**
 * ListSectionTypeGroups
 *
 * The list of section type groups, with a "New group" dialog.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. getHeaderActions() - "New group", added at the end of the list
 * ---------------------------------------------------------
 *
 * @see App\Filament\Resources\SectionTypeGroups\SectionTypeGroupResource
 */

namespace App\Filament\Resources\SectionTypeGroups\Pages;

use App\Filament\Resources\SectionTypeGroups\SectionTypeGroupResource;
use App\Models\SectionTypeGroup;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSectionTypeGroups extends ListRecords
{
    protected static string $resource = SectionTypeGroupResource::class;

    // ──────────────────────────────────────────────
    // 1. getHeaderActions()
    // ──────────────────────────────────────────────
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('New group')
                ->mutateDataUsing(fn (array $data): array => [...$data, 'position' => (int) SectionTypeGroup::query()->max('position') + 1]),
        ];
    }
}
