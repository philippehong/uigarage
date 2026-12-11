<?php

/**
 * IndustryResource
 *
 * Industries have two levels: a group such as "Fintech and finance" and the
 * industries in it such as "Payments". Websites are tagged with the inner
 * level. This list shows the groups; open one to manage its industries.
 * Public filter: ?industry={slug} (a group slug selects all its industries).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings          - model, icon, "Categories" navigation group
 * 2. form()            - group name and slug (slug locked after saving)
 * 3. table()           - groups with how many industries each holds;
 *                        search also finds a group by one of its industries
 * 4. getRelations()    - the industries inside a group
 * 5. getPages()        - list and edit (new groups open in a dialog)
 * ---------------------------------------------------------
 *
 * @see App\Filament\Resources\Industries\RelationManagers\ChildrenRelationManager
 * @see App\Services\Taxonomy\TermDeleter - safe delete
 */

namespace App\Filament\Resources\Industries;

use App\Filament\Resources\Industries\Pages\EditIndustry;
use App\Filament\Resources\Industries\Pages\ListIndustries;
use App\Filament\Resources\Industries\RelationManagers\ChildrenRelationManager;
use App\Filament\Support\TaxonomyFields;
use App\Filament\Support\TaxonomyTable;
use App\Models\Industry;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class IndustryResource extends Resource
{
    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    protected static ?string $model = Industry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = 'Categories';

    protected static ?string $navigationLabel = 'Industries';

    protected static ?string $modelLabel = 'group';

    protected static ?string $pluralModelLabel = 'Industries';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    // Only groups are listed here; their industries are on the group's page.
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereNull('parent_id');
    }

    // ──────────────────────────────────────────────
    // 2. form()
    // ──────────────────────────────────────────────
    public static function form(Schema $schema): Schema
    {
        return $schema->components(TaxonomyFields::nameAndSlug('industries'))->columns(1);
    }

    // ──────────────────────────────────────────────
    // 3. table()
    // ──────────────────────────────────────────────
    // Editors look for "Payments", not for the group it sits in, so the
    // search box also matches the names inside each group.
    public static function table(Table $table): Table
    {
        return TaxonomyTable::configure($table, [
            TextColumn::make('children_count')->counts('children')->label('Industries'),
            TextColumn::make('children.name')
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
            ChildrenRelationManager::class,
        ];
    }

    // ──────────────────────────────────────────────
    // 5. getPages()
    // ──────────────────────────────────────────────
    public static function getPages(): array
    {
        return [
            'index' => ListIndustries::route('/'),
            'edit' => EditIndustry::route('/{record}/edit'),
        ];
    }
}
