<?php

/**
 * FontResource
 *
 * Admin list of fonts with their category (spec 012, FR-007). Editors fix
 * a wrong category here; their choice is then never changed by the rules
 * or the AI. Fonts are created by captures only, so there is no "New".
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings  - model, icon, "Categories" navigation group
 * 2. form()    - category and subcategory
 * 3. table()   - name, category, how it was set, pages; filters
 * 4. getPages() - one page, edit opens in a dialog
 * ---------------------------------------------------------
 *
 * @see App\Services\Fonts\FontCategorizer::setByEditor()
 */

namespace App\Filament\Resources\Fonts;

use App\Filament\Resources\Fonts\Pages\ManageFonts;
use App\Models\Font;
use App\Services\Fonts\FontCategorizer;
use App\Support\Fonts\FontCategory;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class FontResource extends Resource
{
    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    protected static ?string $model = Font::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLanguage;

    protected static string|UnitEnum|null $navigationGroup = 'Categories';

    protected static ?int $navigationSort = 7;

    protected static ?string $recordTitleAttribute = 'name';

    // How each source reads in the list.
    private const SOURCE_LABELS = [
        'editor' => 'Editor',
        'google' => 'Google tags',
        'name' => 'Font name',
        'ai' => 'AI guess',
        'css' => 'CSS fallback',
    ];

    public static function canCreate(): bool
    {
        return false;
    }

    // ──────────────────────────────────────────────
    // 2. form()
    // ──────────────────────────────────────────────
    // Leaving the category empty hands the font back to the rules.
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('category')
                ->options(FontCategory::CATEGORIES)
                ->placeholder('Let the rules decide')
                ->helperText('Your choice is kept on every later capture.'),
            TextInput::make('subcategory')
                ->maxLength(40)
                ->placeholder('Geometric, Didone, Handwritten...'),
        ])->columns(1);
    }

    // ──────────────────────────────────────────────
    // 3. table()
    // ──────────────────────────────────────────────
    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('category')
                    ->formatStateUsing(fn (?string $state) => FontCategory::label($state) ?? 'None')
                    ->placeholder('None')
                    ->badge()
                    ->sortable(),
                TextColumn::make('subcategory')->color('gray')->placeholder('-'),
                TextColumn::make('category_source')
                    ->label('Set by')
                    ->formatStateUsing(fn (?string $state) => self::SOURCE_LABELS[$state ?? ''] ?? '-')
                    ->color(fn (?string $state) => in_array($state, ['ai', 'css'], true) ? 'warning' : 'gray')
                    ->placeholder('-'),
                TextColumn::make('pages_count')->counts('pages')->label('Pages')->sortable(),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('category')->options(FontCategory::CATEGORIES),
                // "AI guess" and "CSS fallback" are the ones worth checking.
                SelectFilter::make('category_source')->label('Set by')->options(self::SOURCE_LABELS),
            ])
            ->paginated([25, 50, 100, 'all'])
            ->recordActions([
                EditAction::make()->using(function (Font $record, array $data): Font {
                    $subcategory = trim((string) ($data['subcategory'] ?? ''));
                    app(FontCategorizer::class)->setByEditor($record, $data['category'] ?? null, $subcategory === '' ? null : $subcategory);

                    return $record;
                }),
            ]);
    }

    // ──────────────────────────────────────────────
    // 4. getPages()
    // ──────────────────────────────────────────────
    public static function getPages(): array
    {
        return [
            'index' => ManageFonts::route('/'),
        ];
    }
}
