<?php

/**
 * StyleResource
 *
 * Admin list of styles: Minimal, Brutalist, Glassmorphism. Public filter: ?style={slug}.
 * Each style has a group (Mood, Era and movement, Technique, Layout) that
 * the public Style filter uses as headings.
 * Editors add, rename and drag to reorder; admins delete (with a
 * replacement for the pages or sections that use the value).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings  - model, icon, "Categories" navigation group
 * 2. form()    - name, slug (locked after saving) and group
 * 3. table()   - shared category list plus the group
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
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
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
        return $schema->components([
            ...TaxonomyFields::nameAndSlug('styles'),
            // Without a group the style shows under "Other" in the filter.
            Select::make('group')
                ->options(Style::GROUPS)
                ->required(),
        ])->columns(1);
    }

    // ──────────────────────────────────────────────
    // 3. table()
    // ──────────────────────────────────────────────
    public static function table(Table $table): Table
    {
        return TaxonomyTable::configure($table, [
            TextColumn::make('group')
                ->formatStateUsing(fn (?string $state): string => Style::GROUPS[$state ?? ''] ?? 'Other')
                ->badge()
                ->color('gray'),
        ]);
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
