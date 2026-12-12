<?php

/**
 * ManageFonts
 *
 * The one font screen: list and "Edit" dialog. No "New": captures add fonts.
 *
 * @see App\Filament\Resources\Fonts\FontResource
 */

namespace App\Filament\Resources\Fonts\Pages;

use App\Filament\Resources\Fonts\FontResource;
use Filament\Resources\Pages\ManageRecords;

class ManageFonts extends ManageRecords
{
    protected static string $resource = FontResource::class;
}
