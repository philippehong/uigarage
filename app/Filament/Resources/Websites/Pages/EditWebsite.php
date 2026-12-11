<?php

/**
 * EditWebsite
 *
 * Edit a website's name, industries, styles and description, and see its
 * pages below.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. getHeaderActions() - Approve all pages; delete is not offered yet
 * ---------------------------------------------------------
 */

namespace App\Filament\Resources\Websites\Pages;

use App\Filament\Actions\ApproveWebsiteAction;
use App\Filament\Resources\Websites\WebsiteResource;
use Filament\Resources\Pages\EditRecord;

class EditWebsite extends EditRecord
{
    protected static string $resource = WebsiteResource::class;

    // ──────────────────────────────────────────────
    // 1. getHeaderActions()
    // ──────────────────────────────────────────────
    // Delete would remove captures and published sections. It comes back
    // with the takedown flow, which also cleans the public files.
    protected function getHeaderActions(): array
    {
        return [ApproveWebsiteAction::make()];
    }
}
