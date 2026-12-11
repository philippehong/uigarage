<?php

/**
 * ListPages
 *
 * The review queue screen. No header actions: pages come from the station.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings - resource and title
 * ---------------------------------------------------------
 *
 * @see App\Filament\Resources\Pages\Tables\PagesTable - the table itself
 */

namespace App\Filament\Resources\Pages\Pages;

use App\Filament\Resources\Pages\PageResource;
use Filament\Resources\Pages\ListRecords;

class ListPages extends ListRecords
{
    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    protected static string $resource = PageResource::class;

    protected static ?string $title = 'Review queue';
}
