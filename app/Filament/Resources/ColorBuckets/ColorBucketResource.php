<?php

/**
 * ColorBucketResource
 *
 * Admin list of colour buckets (hues such as Blue and tones such as Dark).
 * Editors can rename them and drag to reorder. They cannot add or delete one: the station computes which
 * bucket a colour falls in (station/lib/colors.mjs), so a bucket only
 * exists when that code knows it.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings   - model, icon, "Categories" navigation group
 * 2. form()     - name and locked slug
 * 3. table()    - shared list plus kind and a kind filter
 * 4. getPages() - one page, edit opens in a dialog
 * ---------------------------------------------------------
 */

namespace App\Filament\Resources\ColorBuckets;

use App\Enums\ColorBucketKind;
use App\Filament\Resources\ColorBuckets\Pages\ManageColorBuckets;
use App\Filament\Support\TaxonomyTable;
use App\Models\ColorBucket;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class ColorBucketResource extends Resource
{
    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    protected static ?string $model = ColorBucket::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static string|UnitEnum|null $navigationGroup = 'Categories';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Colours';

    protected static ?string $modelLabel = 'colour';

    protected static ?string $recordTitleAttribute = 'name';

    // ──────────────────────────────────────────────
    // 2. form()
    // ──────────────────────────────────────────────
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(100),
            TextInput::make('slug')
                ->disabled()
                ->dehydrated(false)
                ->helperText('Locked: the capture station sends this slug.'),
        ])->columns(1);
    }

    // ──────────────────────────────────────────────
    // 3. table()
    // ──────────────────────────────────────────────
    public static function table(Table $table): Table
    {
        return TaxonomyTable::configure($table, [
            TextColumn::make('kind')->badge()->formatStateUsing(fn (ColorBucketKind $state) => ucfirst($state->value)),
        ], deletable: false)
            ->filters([
                SelectFilter::make('kind')->options([
                    ColorBucketKind::Hue->value => 'Hue',
                    ColorBucketKind::Tone->value => 'Tone',
                ]),
            ]);
    }

    // ──────────────────────────────────────────────
    // 4. getPages()
    // ──────────────────────────────────────────────
    public static function getPages(): array
    {
        return [
            'index' => ManageColorBuckets::route('/'),
        ];
    }
}
