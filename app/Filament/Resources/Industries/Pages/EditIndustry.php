<?php

/**
 * EditIndustry
 *
 * One group: its name on top, the industries inside it below
 * (see ChildrenRelationManager).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. getHeaderActions() - Delete, refused while the group holds industries
 * ---------------------------------------------------------
 *
 * @see App\Filament\Resources\Industries\IndustryResource
 */

namespace App\Filament\Resources\Industries\Pages;

use App\Filament\Actions\DeleteTermAction;
use App\Filament\Resources\Industries\IndustryResource;
use Filament\Resources\Pages\EditRecord;

class EditIndustry extends EditRecord
{
    protected static string $resource = IndustryResource::class;

    // ──────────────────────────────────────────────
    // 1. getHeaderActions()
    // ──────────────────────────────────────────────
    // After a delete there is nothing left to edit, so go back to the list.
    protected function getHeaderActions(): array
    {
        return [
            DeleteTermAction::make()->after(fn () => $this->getRecord()->exists ? null : $this->redirect(IndustryResource::getUrl('index'))),
        ];
    }
}
