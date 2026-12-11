<?php

/**
 * EditWebsite
 *
 * Edit a website's name, industries, styles and description, and see its
 * pages below. First of two tabs; the second is EditStyleGuide.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. getHeaderActions() - none: deleting a website is not offered yet
 * ---------------------------------------------------------
 */

namespace App\Filament\Resources\Websites\Pages;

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
    // Delete would remove captures and published sections. It comes back
    // with the takedown flow, which also cleans the public files.
    protected function getHeaderActions(): array
    {
        return [];
    }
}
