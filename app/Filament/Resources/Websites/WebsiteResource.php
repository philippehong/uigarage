<?php

/**
 * WebsiteResource
 *
 * Admin screen for websites: editors add a domain, it waits as queued until
 * the station takes it, and they set its industry and styles later.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings      - model, icon, navigation
 * 2. form()/table() - delegated to Schemas/ and Tables/
 * 3. getRelations() - the website's pages
 * 4. getPages()     - list, create, edit, style guide
 * 5. getRecordSubNavigation() - Details and Style guide tabs
 * ---------------------------------------------------------
 *
 * @see App\Models\Website::queueFromDomain() - how a domain becomes a website
 */

namespace App\Filament\Resources\Websites;

use App\Filament\Resources\Websites\Pages\CreateWebsite;
use App\Filament\Resources\Websites\Pages\EditStyleGuide;
use App\Filament\Resources\Websites\Pages\EditWebsite;
use App\Filament\Resources\Websites\Pages\ListWebsites;
use App\Filament\Resources\Websites\RelationManagers\PagesRelationManager;
use App\Filament\Resources\Websites\Schemas\WebsiteForm;
use App\Filament\Resources\Websites\Tables\WebsitesTable;
use App\Models\Website;
use BackedEnum;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Resources\Pages\Page;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class WebsiteResource extends Resource
{
    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    protected static ?string $model = Website::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    // Details and Style guide show as tabs on top, so the style guide
    // tables get the full width.
    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    // ──────────────────────────────────────────────
    // 2. form() / table()
    // ──────────────────────────────────────────────
    public static function form(Schema $schema): Schema
    {
        return WebsiteForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return WebsitesTable::configure($table);
    }

    // ──────────────────────────────────────────────
    // 3. getRelations()
    // ──────────────────────────────────────────────
    public static function getRelations(): array
    {
        return [
            PagesRelationManager::class,
        ];
    }

    // ──────────────────────────────────────────────
    // 4. getPages()
    // ──────────────────────────────────────────────
    public static function getPages(): array
    {
        return [
            'index' => ListWebsites::route('/'),
            'create' => CreateWebsite::route('/create'),
            'edit' => EditWebsite::route('/{record}/edit'),
            'style-guide' => EditStyleGuide::route('/{record}/style-guide'),
        ];
    }

    // ──────────────────────────────────────────────
    // 5. getRecordSubNavigation()
    // ──────────────────────────────────────────────
    // Tabs above a website: its details (with pages) and its style guide.
    public static function getRecordSubNavigation(Page $page): array
    {
        return $page->generateNavigationItems([
            EditWebsite::class,
            EditStyleGuide::class,
        ]);
    }
}
