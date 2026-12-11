<?php

/**
 * EditStyleGuide
 *
 * The "Style guide" tab of a website in admin. Editors fix what the
 * builder got wrong: the summary, a font's or text style's display name,
 * a colour's name, hidden items (a cookie-banner colour, a stray font),
 * the main brand colour and the main fonts. The fixes are saved on the
 * website and applied to the guide at once, and again on every rebuild.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings                  - title, tab label
 * 2. form()                    - summary, brand colour, four lists
 * 3. mutateFormDataBeforeFill() - rows from the raw guide plus saved edits
 * 4. handleRecordUpdate()      - rows to edits, save, apply to the guide
 * 5. getHeaderActions()        - view the public guide; no Pages list here
 * 6. Helpers                   - raw guide, colour options, button text
 * ---------------------------------------------------------
 *
 * @see App\Services\StyleGuides\StyleGuideEdits - how the edits apply
 */

namespace App\Filament\Resources\Websites\Pages;

use App\Filament\Resources\Websites\WebsiteResource;
use App\Models\Website;
use App\Services\StyleGuides\StyleGuideEdits;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

class EditStyleGuide extends EditRecord
{
    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    protected static string $resource = WebsiteResource::class;

    protected static ?string $navigationLabel = 'Style guide';

    protected static ?string $title = 'Style guide';

    // ──────────────────────────────────────────────
    // 2. form()
    // ──────────────────────────────────────────────
    // Each list shows every item the builder found, hidden ones too, so an
    // editor can bring one back. An empty name keeps the measured one.
    public function form(Schema $schema): Schema
    {
        $hasGuide = $this->rawGuide() !== null;

        // One column: the lists are tables and need the full width.
        return $schema->columns(1)->components([
            Text::make('No style guide yet. It is built when the first page of this website is approved.')
                ->visible(! $hasGuide),
            Section::make('Overview')
                ->visible($hasGuide)
                ->schema([
                    Textarea::make('summary')
                        ->label('Summary')
                        ->rows(3)
                        ->maxLength(600)
                        ->placeholder(fn () => (string) ($this->rawGuide()['summary'] ?? ''))
                        ->helperText('Leave empty to use the summary built from the pages.'),
                    Select::make('brand_color')
                        ->label('Main brand colour')
                        ->options(fn () => $this->colorOptions())
                        ->placeholder('As measured')
                        ->helperText('Shown first in Brand, even when it was measured as another role.'),
                ]),
            Section::make('Fonts')
                ->visible($hasGuide)
                ->schema([
                    Repeater::make('fonts')
                        ->hiddenLabel()
                        ->addable(false)->deletable(false)->reorderable(false)
                        ->table([
                            TableColumn::make('Font'),
                            TableColumn::make('Show as'),
                            TableColumn::make('Main font'),
                            TableColumn::make('Hide'),
                        ])
                        ->schema([
                            Hidden::make('key'),
                            TextInput::make('name')->disabled()->dehydrated(false),
                            TextInput::make('label')->placeholder('Same as the font')->maxLength(80),
                            Toggle::make('main'),
                            Toggle::make('hidden'),
                        ]),
                ]),
            Section::make('Text styles')
                ->visible($hasGuide)
                ->schema([
                    Repeater::make('type_scale')
                        ->hiddenLabel()
                        ->addable(false)->deletable(false)->reorderable(false)
                        ->table([
                            TableColumn::make('Style'),
                            TableColumn::make('Sample'),
                            TableColumn::make('Show as'),
                            TableColumn::make('Hide'),
                        ])
                        ->schema([
                            Hidden::make('key'),
                            TextInput::make('name')->disabled()->dehydrated(false),
                            TextInput::make('sample')->disabled()->dehydrated(false),
                            TextInput::make('label')->placeholder('Same as the style')->maxLength(60),
                            Toggle::make('hidden'),
                        ]),
                ]),
            Section::make('Colours')
                ->visible($hasGuide)
                ->description('A colour can appear in several roles. Hiding or naming it applies everywhere.')
                ->schema([
                    Repeater::make('colors')
                        ->hiddenLabel()
                        ->addable(false)->deletable(false)->reorderable(false)
                        ->table([
                            TableColumn::make('Colour'),
                            TableColumn::make('Roles'),
                            TableColumn::make('Name'),
                            TableColumn::make('Hide'),
                        ])
                        ->schema([
                            Hidden::make('key'),
                            ColorPicker::make('swatch')->disabled()->dehydrated(false),
                            TextInput::make('roles')->disabled()->dehydrated(false),
                            TextInput::make('label')->placeholder('Optional, e.g. Blurple')->maxLength(40),
                            Toggle::make('hidden'),
                        ]),
                ]),
            Section::make('Buttons')
                ->visible($hasGuide)
                ->schema([
                    Repeater::make('buttons')
                        ->hiddenLabel()
                        ->addable(false)->deletable(false)->reorderable(false)
                        ->table([
                            TableColumn::make('Button'),
                            TableColumn::make('Hide'),
                        ])
                        ->schema([
                            Hidden::make('key'),
                            TextInput::make('name')->disabled()->dehydrated(false),
                            Toggle::make('hidden'),
                        ]),
                ]),
        ]);
    }

    // ──────────────────────────────────────────────
    // 3. mutateFormDataBeforeFill()
    // ──────────────────────────────────────────────
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $raw = $this->rawGuide() ?? [];
        $edits = $this->website()->style_guide_edits ?? [];
        $edit = fn (string $part, string $key): array => (array) ($edits[$part][$key] ?? []);

        $colors = [];
        foreach ((array) ($raw['colors'] ?? []) as $role => $list) {
            foreach ((array) $list as $color) {
                $hex = strtoupper((string) ($color['hex'] ?? ''));
                if ($hex === '') {
                    continue;
                }
                $colors[$hex] ??= ['key' => $hex, 'swatch' => $hex, 'roles' => [], ...$this->editFields($edit('colors', $hex))];
                $colors[$hex]['roles'][] = ucfirst((string) $role);
            }
        }

        return [
            'summary' => $edits['summary'] ?? null,
            'brand_color' => $edits['brand_color'] ?? null,
            'fonts' => array_map(fn (array $font) => [
                'key' => $font['slug'],
                'name' => $font['name'],
                ...$this->editFields($edit('fonts', (string) $font['slug'])),
                'main' => (bool) ($edit('fonts', (string) $font['slug'])['main'] ?? false),
            ], array_values(array_filter((array) ($raw['fonts'] ?? []), 'is_array'))),
            'type_scale' => array_map(fn (array $role) => [
                'key' => $role['role'],
                'name' => $role['role'].' · '.($role['font'] ?? '').' '.($role['size'] ?? '').'px',
                'sample' => $role['sample'] ?? '',
                ...$this->editFields($edit('type_scale', (string) $role['role'])),
            ], array_values(array_filter((array) ($raw['type_scale'] ?? []), 'is_array'))),
            'colors' => array_values(array_map(fn (array $row) => [...$row, 'roles' => implode(', ', array_unique($row['roles']))], $colors)),
            'buttons' => array_map(fn (array $button) => [
                'key' => StyleGuideEdits::buttonKey($button),
                'name' => $this->buttonText($button),
                'hidden' => (bool) ($edit('buttons', StyleGuideEdits::buttonKey($button))['hidden'] ?? false),
            ], array_values(array_filter((array) ($raw['buttons'] ?? []), 'is_array'))),
        ];
    }

    // ──────────────────────────────────────────────
    // 4. handleRecordUpdate()
    // ──────────────────────────────────────────────
    // Only the website's edits change. The guide gets them applied right
    // away, so the public page updates without waiting for a rebuild.
    /** @param  array<string, mixed>  $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Website $record */
        $edits = ['summary' => $data['summary'] ?? null, 'brand_color' => $data['brand_color'] ?? null];
        foreach (['fonts', 'type_scale', 'colors', 'buttons'] as $part) {
            foreach ((array) ($data[$part] ?? []) as $row) {
                $edits[$part][(string) $row['key']] = $row;
            }
        }

        $record->forceFill(['style_guide_edits' => StyleGuideEdits::clean($edits)])->save();

        $guide = $record->styleGuide()->first();
        if ($guide !== null) {
            $raw = $guide->rawData();
            $guide->forceFill([
                'raw_data' => $raw,
                'data' => app(StyleGuideEdits::class)->apply($raw, $record->style_guide_edits),
            ])->save();
        }

        return $record;
    }

    // ──────────────────────────────────────────────
    // 5. getHeaderActions()
    // ──────────────────────────────────────────────
    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')
                ->label('View style guide')
                ->color('gray')
                ->url(fn () => Route::has('sites.style-guide') ? route('sites.style-guide', $this->website()) : null, shouldOpenInNewTab: true)
                ->visible(fn () => $this->rawGuide() !== null && $this->website()->published_at !== null),
        ];
    }

    // The website's Pages list belongs to the Details tab only.
    public function getRelationManagers(): array
    {
        return [];
    }

    // ──────────────────────────────────────────────
    // 6. Helpers
    // ──────────────────────────────────────────────
    private function website(): Website
    {
        /** @var Website $website */
        $website = $this->getRecord();

        return $website;
    }

    /** @return array<string, mixed>|null */
    private function rawGuide(): ?array
    {
        return $this->website()->styleGuide?->rawData();
    }

    /**
     * @param  array<string, mixed>  $edit
     * @return array{label: string|null, hidden: bool}
     */
    private function editFields(array $edit): array
    {
        return ['label' => $edit['label'] ?? null, 'hidden' => (bool) ($edit['hidden'] ?? false)];
    }

    /** @return array<string, string> */
    private function colorOptions(): array
    {
        $options = [];
        foreach ((array) ($this->rawGuide()['colors'] ?? []) as $role => $list) {
            foreach ((array) $list as $color) {
                $hex = strtoupper((string) ($color['hex'] ?? ''));
                if ($hex !== '' && ! isset($options[$hex])) {
                    $options[$hex] = "{$hex} (".ucfirst((string) $role).')';
                }
            }
        }

        return $options;
    }

    /** @param  array<string, mixed>  $button */
    private function buttonText(array $button): string
    {
        $label = trim((string) ($button['label'] ?? '')) ?: 'Button';
        $variant = ($button['variant'] ?? '') === 'filled' ? 'Filled' : 'Outline';

        return "{$label} · {$variant} · ".($button['background'] ?? 'no fill');
    }
}
