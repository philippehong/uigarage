<?php

/**
 * CreateWebsite
 *
 * Adds a website to the capture queue from a domain.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. handleRecordCreation() - clean the domain, pick name and slug
 * 2. getRedirectUrl()       - back to the list
 * ---------------------------------------------------------
 *
 * @see App\Models\Website::queueFromDomain()
 */

namespace App\Filament\Resources\Websites\Pages;

use App\Filament\Resources\Websites\WebsiteResource;
use App\Models\Website;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateWebsite extends CreateRecord
{
    protected static string $resource = WebsiteResource::class;

    // ──────────────────────────────────────────────
    // 1. handleRecordCreation()
    // ──────────────────────────────────────────────
    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        return Website::queueFromDomain((string) $data['domain'], $data['name'] ?? null);
    }

    // ──────────────────────────────────────────────
    // 2. getRedirectUrl()
    // ──────────────────────────────────────────────
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
