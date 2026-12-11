<?php

/**
 * SectionTypeGroupResource
 *
 * Section types live in groups ("Hero and intro" holds Hero, Product
 * screenshot, ...). This list shows the groups; open one to manage its
 * types. Public filter: ?section={slug}. Types the capture station sends
 * (Hero, Navbar, Footer, ...) can be renamed but not deleted.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings          - model, icon, "Categories" navigation group
 * 2. form()            - group name and slug (slug locked after saving)
 * 3. table()           - groups with how many types each holds;
 *                        search also finds a group by one of its types
 * 4. getRelations()    - the types inside a group
 * 5. getPages()        - list and edit (new groups open in a dialog)
 * ---------------------------------------------------------
 *
 * @see App\Filament\Resources\SectionTypeGroups\RelationManagers\TypesRelationManager
 * @see App\Services\Taxonomy\TermDeleter - safe delete
 */

namespace App\Filament\Resources\SectionTypeGroups;

use App\Filament\Resources\SectionTypeGroups\Pages\EditSectionTypeGroup;
use App\Filament\Resources\SectionTypeGroups\Pages\ListSectionTypeGroups;
use App\Filament\Resources\SectionTypeGroups\RelationManagers\TypesRelationManager;
use App\Filament\Support\TaxonomyFields;
use App\Filament\Support\TaxonomyTable;
use App\Models\SectionTypeGroup;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class SectionTypeGroupResource extends Resource
{
    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    protected static ?string $model = SectionTypeGroup::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'Categories';

    protected static ?string $navigationLabel = 'Section types';

    protected static ?string $modelLabel = 'group';

    protected static ?string $pluralModelLabel = 'Section types';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'name';

    // ──────────────────────────────────────────────
    // 2. form()
    // ──────────────────────────────────────────────
    public static function form(Schema $schema): Schema
    {
        return $schema->components(TaxonomyFields::nameAndSlug('section_type_groups'))->columns(1);
    }

    // ──────────────────────────────────────────────
    // 3. table()
    // ──────────────────────────────────────────────
    // Editors look for "Payments", not for the group it sits in, so the
    // search box also matches the names inside each group.
    public static function table(Table $table): Table
    {
        return TaxonomyTable::configure($table, [
            TextColumn::make('types_count')->counts('types')->label('Section types'),
            TextColumn::make('types.name')
                ->label('Includes')
                ->listWithLineBreaks()
                ->limitList(3)
                ->expandableLimitedList()
                ->searchable(),
        ], showUsage: false);
    }

    // ──────────────────────────────────────────────
    // 4. getRelations()
    // ──────────────────────────────────────────────
    public static function getRelations(): array
    {
        return [
            TypesRelationManager::class,
        ];
    }

    // ──────────────────────────────────────────────
    // 5. getPages()
    // ──────────────────────────────────────────────
    public static function getPages(): array
    {
        return [
            'index' => ListSectionTypeGroups::route('/'),
            'edit' => EditSectionTypeGroup::route('/{record}/edit'),
        ];
    }
}
