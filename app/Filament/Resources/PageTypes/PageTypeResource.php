<?php

/**
 * PageTypeResource
 *
 * Admin list of page types: Home, Pricing, Blog post. Public links: /pages/{slug}.
 * Editors add, rename and drag to reorder; admins delete (with a
 * replacement for the pages or sections that use the value).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings  - model, icon, "Categories" navigation group
 * 2. form()    - name and slug (slug locked after saving)
 * 3. table()   - shared category list
 * 4. getPages() - one page, create and edit open in a dialog
 * ---------------------------------------------------------
 *
 * @see App\Filament\Support\TaxonomyTable - the list
 * @see App\Services\Taxonomy\TermDeleter - safe delete
 */

namespace App\Filament\Resources\PageTypes;

use App\Filament\Resources\PageTypes\Pages\ManagePageTypes;
use App\Filament\Support\TaxonomyFields;
use App\Filament\Support\TaxonomyTable;
use App\Models\PageType;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class PageTypeResource extends Resource
{
    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    protected static ?string $model = PageType::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Categories';

    protected static ?string $pluralModelLabel = 'Page types';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    // ──────────────────────────────────────────────
    // 2. form()
    // ──────────────────────────────────────────────
    public static function form(Schema $schema): Schema
    {
        return $schema->components(TaxonomyFields::nameAndSlug('page_types'))->columns(1);
    }

    // ──────────────────────────────────────────────
    // 3. table()
    // ──────────────────────────────────────────────
    public static function table(Table $table): Table
    {
        return TaxonomyTable::configure($table);
    }

    // ──────────────────────────────────────────────
    // 4. getPages()
    // ──────────────────────────────────────────────
    public static function getPages(): array
    {
        return [
            'index' => ManagePageTypes::route('/'),
        ];
    }
}
