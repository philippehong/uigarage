<?php

/**
 * StyleResource
 *
 * Admin list of styles: Minimal, Bento grid, Brutalist. Public filter: ?style={slug}.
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

namespace App\Filament\Resources\Styles;

use App\Filament\Resources\Styles\Pages\ManageStyles;
use App\Filament\Support\TaxonomyFields;
use App\Filament\Support\TaxonomyTable;
use App\Models\Style;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class StyleResource extends Resource
{
    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    protected static ?string $model = Style::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = 'Categories';

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'name';

    // ──────────────────────────────────────────────
    // 2. form()
    // ──────────────────────────────────────────────
    public static function form(Schema $schema): Schema
    {
        return $schema->components(TaxonomyFields::nameAndSlug('styles'))->columns(1);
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
            'index' => ManageStyles::route('/'),
        ];
    }
}
