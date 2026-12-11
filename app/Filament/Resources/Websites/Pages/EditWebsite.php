<?php

/**
 * EditWebsite
 *
 * Edit a website's name, industries, styles and description, and see its
 * pages below. First of two tabs; the second is EditStyleGuide.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. getHeaderActions() - Delete website (typed-domain confirm), then back to the list
 * ---------------------------------------------------------
 */

namespace App\Filament\Resources\Websites\Pages;

use App\Filament\Actions\DeleteWebsiteAction;
use App\Filament\Resources\Websites\WebsiteResource;
use Filament\Resources\Pages\EditRecord;

class EditWebsite extends EditRecord
{
    protected static string $resource = WebsiteResource::class;

    // The first tab; the second is the style guide (EditStyleGuide).
    protected static ?string $navigationLabel = 'Details';

    // ──────────────────────────────────────────────
    // 1. getHeaderActions()
    // ──────────────────────────────────────────────
    // Deleting leaves nothing to edit, so the page goes back to the list.
    protected function getHeaderActions(): array
    {
        return [
            DeleteWebsiteAction::make(fn () => $this->redirect(WebsiteResource::getUrl('index'))),
        ];
    }
}
