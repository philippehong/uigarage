<?php

/**
 * ManageColorBuckets
 *
 * The colour list. No "New" button: buckets come from the station's
 * colour code, not from editors.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. getHeaderActions() - none
 * ---------------------------------------------------------
 *
 * @see App\Filament\Resources\ColorBuckets\ColorBucketResource
 */

namespace App\Filament\Resources\ColorBuckets\Pages;

use App\Filament\Resources\ColorBuckets\ColorBucketResource;
use Filament\Resources\Pages\ManageRecords;

class ManageColorBuckets extends ManageRecords
{
    protected static string $resource = ColorBucketResource::class;

    // ──────────────────────────────────────────────
    // 1. getHeaderActions()
    // ──────────────────────────────────────────────
    protected function getHeaderActions(): array
    {
        return [];
    }
}
