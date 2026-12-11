<?php

/**
 * EditSectionTypeGroup
 *
 * One group: its name on top, the types inside it below
 * (see TypesRelationManager).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. getHeaderActions() - Delete, refused while the group holds types
 * ---------------------------------------------------------
 *
 * @see App\Filament\Resources\SectionTypeGroups\SectionTypeGroupResource
 */

namespace App\Filament\Resources\SectionTypeGroups\Pages;

use App\Filament\Actions\DeleteTermAction;
use App\Filament\Resources\SectionTypeGroups\SectionTypeGroupResource;
use Filament\Resources\Pages\EditRecord;

class EditSectionTypeGroup extends EditRecord
{
    protected static string $resource = SectionTypeGroupResource::class;

    // ──────────────────────────────────────────────
    // 1. getHeaderActions()
    // ──────────────────────────────────────────────
    // After a delete there is nothing left to edit, so go back to the list.
    protected function getHeaderActions(): array
    {
        return [
            DeleteTermAction::make()->after(fn () => $this->getRecord()->exists ? null : $this->redirect(SectionTypeGroupResource::getUrl('index'))),
        ];
    }
}
