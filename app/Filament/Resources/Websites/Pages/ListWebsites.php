<?php

/**
 * ListWebsites
 *
 * The website list screen, with the button to add a website.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. getHeaderActions() - Add website
 * ---------------------------------------------------------
 *
 * @see App\Filament\Resources\Websites\Tables\WebsitesTable - the table
 */

namespace App\Filament\Resources\Websites\Pages;

use App\Filament\Resources\Websites\WebsiteResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListWebsites extends ListRecords
{
    protected static string $resource = WebsiteResource::class;

    // ──────────────────────────────────────────────
    // 1. getHeaderActions()
    // ──────────────────────────────────────────────
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add website'),
        ];
    }
}
