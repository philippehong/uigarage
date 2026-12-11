<?php

/**
 * KeywordResource
 *
 * Admin list of keywords (the free tags on sections, such as "dark mode"
 * or "gradient"). The station and review add new ones, so this screen is
 * mostly for cleaning up: rename, approve, merge a duplicate into another
 * keyword (Delete with "Move them to"), or remove one.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings  - model, icon, "Categories" navigation group
 * 2. form()    - name (unique), slug (locked after saving), status
 * 3. table()   - shared list plus status and a status filter
 * 4. getPages() - one page, create and edit open in a dialog
 * ---------------------------------------------------------
 *
 * Only approved keywords show in public filters (BrowseFilters).
 *
 * @see App\Services\Taxonomy\TermDeleter - merge and delete
 */

namespace App\Filament\Resources\Keywords;

use App\Enums\KeywordStatus;
use App\Filament\Resources\Keywords\Pages\ManageKeywords;
use App\Filament\Support\TaxonomyFields;
use App\Filament\Support\TaxonomyTable;
use App\Models\Keyword;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class KeywordResource extends Resource
{
    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    protected static ?string $model = Keyword::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHashtag;

    protected static string|UnitEnum|null $navigationGroup = 'Categories';

    protected static ?int $navigationSort = 6;

    protected static ?string $recordTitleAttribute = 'name';

    // ──────────────────────────────────────────────
    // 2. form()
    // ──────────────────────────────────────────────
    // Keyword names are unique too (two "Gradient" keywords would split
    // the same sections in two filters).
    public static function form(Schema $schema): Schema
    {
        [$name, $slug] = TaxonomyFields::nameAndSlug('keywords');

        return $schema->components([
            $name->unique('keywords', 'name', ignoreRecord: true),
            $slug,
            Select::make('status')
                ->options(self::statusOptions())
                ->default(KeywordStatus::Approved->value)
                ->required()
                ->helperText('Only approved keywords appear in public filters.'),
        ])->columns(1);
    }

    // ──────────────────────────────────────────────
    // 3. table()
    // ──────────────────────────────────────────────
    public static function table(Table $table): Table
    {
        return TaxonomyTable::configure($table, [
            TextColumn::make('status')
                ->badge()
                ->formatStateUsing(fn (KeywordStatus $state) => ucfirst($state->value))
                ->color(fn (KeywordStatus $state) => $state === KeywordStatus::Approved ? 'success' : 'warning'),
        ], reorderable: false)
            ->filters([
                SelectFilter::make('status')->options(self::statusOptions()),
            ]);
    }

    /** @return array<string, string> */
    private static function statusOptions(): array
    {
        return collect(KeywordStatus::cases())->mapWithKeys(fn (KeywordStatus $status) => [$status->value => ucfirst($status->value)])->all();
    }

    // ──────────────────────────────────────────────
    // 4. getPages()
    // ──────────────────────────────────────────────
    public static function getPages(): array
    {
        return [
            'index' => ManageKeywords::route('/'),
        ];
    }
}
