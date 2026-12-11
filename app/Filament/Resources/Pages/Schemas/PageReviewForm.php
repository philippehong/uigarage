<?php

/**
 * PageReviewForm
 *
 * The review screen form: the master image with section boxes, page
 * fields, website fields (first page only) and one card per section.
 * Fields the AI was unsure of get an "AI unsure" hint.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. configure()       - the whole layout
 * 2. pageFields()      - master preview, page type, description
 * 3. websiteFields()   - industry, styles, description (first page only)
 * 4. sectionsField()   - one repeater item per section, no add or delete
 * 5. unsureHint()      - marks a field the AI flagged as low confidence
 * 6. sectionFor()      - finds a section of the record by id
 * ---------------------------------------------------------
 *
 * @see App\Services\Review\PageReviewService::formState() - fills this form
 * @see resources/views/filament/review/*.blade.php         - the image views
 */

namespace App\Filament\Resources\Pages\Schemas;

use App\Enums\PageStatus;
use App\Enums\SectionRejectionReason;
use App\Filament\Support\TaxonomyOptions;
use App\Models\Page;
use App\Models\Section as SectionModel;
use App\Models\SectionType;
use Closure;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class PageReviewForm
{
    // ──────────────────────────────────────────────
    // 1. configure()
    // ──────────────────────────────────────────────
    // Everything is read-only once the page left review, so a published
    // page cannot be edited by accident (spec clarification 5).
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Group::make([
                    self::pageFields(),
                    self::websiteFields(),
                    self::sectionsField(),
                ])->disabled(fn (?Page $record) => $record?->status !== PageStatus::InReview),
            ]);
    }

    // ──────────────────────────────────────────────
    // 2. pageFields()
    // ──────────────────────────────────────────────
    private static function pageFields(): Section
    {
        return Section::make('Page')
            ->columns(2)
            ->schema([
                View::make('filament.review.master-preview')
                    ->viewData(fn (?Page $record) => ['page' => $record])
                    ->columnSpanFull(),
                Select::make('page_type_id')
                    ->label('Page type')
                    ->options(fn () => TaxonomyOptions::pageTypes())
                    ->searchable()
                    ->required(),
                Textarea::make('description')
                    ->label('Page description')
                    ->rows(3)
                    ->maxLength(2000),
            ]);
    }

    // ──────────────────────────────────────────────
    // 3. websiteFields()
    // ──────────────────────────────────────────────
    // Website fields are only shown on the website's first page. Later pages
    // inherit them, so one site never gets two different industries.
    private static function websiteFields(): Section
    {
        return Section::make('Website')
            ->description('Set once, on the first page of a website.')
            ->statePath('website')
            ->columns(2)
            ->visible(fn (?Page $record) => $record?->isFirstPageOfWebsite() ?? false)
            ->schema([
                Select::make('industry_id')
                    ->label('Main industry')
                    ->options(fn () => TaxonomyOptions::industries())
                    ->searchable()
                    ->required(),
                Select::make('secondary_industry_id')
                    ->label('Second industry')
                    ->options(fn () => TaxonomyOptions::industries())
                    ->searchable()
                    ->different('industry_id'),
                Select::make('styles')
                    ->label('Website styles')
                    ->options(fn () => TaxonomyOptions::styles())
                    ->multiple()
                    ->searchable()
                    ->helperText('Applies to every page and section of this site. Pick as many as fit.'),
                Textarea::make('description')
                    ->label('Website description')
                    ->rows(3)
                    ->maxLength(2000),
            ]);
    }

    // ──────────────────────────────────────────────
    // 4. sectionsField()
    // ──────────────────────────────────────────────
    // Sections come from the station. The editor fixes their tags or hides
    // one, but cannot add, delete or reorder: cut lines are a later feature.
    private static function sectionsField(): Repeater
    {
        return Repeater::make('sections')
            ->label('Sections')
            ->addable(false)
            ->deletable(false)
            ->reorderable(false)
            ->collapsible()
            // Untitled sections are labelled by their type, so the list reads
            // "Hero", "Pricing table" instead of a row of "Untitled".
            ->itemLabel(fn (array $state) => (trim((string) ($state['title'] ?? '')) ?: (SectionType::query()->whereKey($state['section_type_id'] ?? 0)->value('name') ?? 'Untitled section')).(filled($state['rejection_reason'] ?? null) ? ' (rejected)' : (($state['is_hidden'] ?? false) ? ' (hidden)' : '')))
            ->columns(2)
            ->schema([
                Hidden::make('id'),
                View::make('filament.review.section-crop')
                    ->viewData(fn (Get $get, ?Page $record) => [
                        'page' => $record,
                        'section' => self::sectionFor($record, $get('id')),
                    ])
                    ->columnSpanFull(),
                Select::make('section_type_id')
                    ->label('Section type')
                    ->options(fn () => TaxonomyOptions::sectionTypes())
                    ->searchable()
                    ->required()
                    ->hint(self::unsureHint('section_type')),
                TextInput::make('title')
                    ->label('Title')
                    ->maxLength(255)
                    ->hint(self::unsureHint('title')),
                Select::make('styles')
                    ->label('Styles')
                    ->options(fn () => TaxonomyOptions::styles())
                    ->multiple()
                    ->maxItems(3)
                    ->hint(self::unsureHint('styles')),
                TagsInput::make('keywords')
                    ->label('Keywords')
                    ->helperText('New keywords you keep are approved.')
                    ->hint(self::unsureHint('keywords')),
                Textarea::make('description')
                    ->label('Description')
                    ->rows(2)
                    ->maxLength(2000)
                    ->columnSpanFull()
                    ->hint(self::unsureHint('description')),
                Toggle::make('is_hidden')
                    ->label('Hide this section')
                    ->helperText('Hidden sections are never published. Use Reject instead when the capture got it wrong.'),
                // Reject tells the capture script what it got wrong (spec 004,
                // US2). `php artisan review:lessons` groups these reasons.
                Select::make('rejection_reason')
                    ->label('Reject this section')
                    ->placeholder('Not rejected')
                    ->options(SectionRejectionReason::options())
                    ->live()
                    ->helperText('A rejected section is never published, and its reason becomes a lesson for the capture.'),
                Textarea::make('rejection_note')
                    ->label('What went wrong?')
                    ->rows(2)
                    ->maxLength(1000)
                    ->visible(fn (Get $get) => filled($get('rejection_reason')))
                    ->required(fn (Get $get) => $get('rejection_reason') === SectionRejectionReason::Other->value),
            ]);
    }

    // ──────────────────────────────────────────────
    // 5. unsureHint()
    // ──────────────────────────────────────────────
    // The station lists the fields the model was unsure about. Showing a
    // hint on exactly those fields tells the editor where to look first.
    private static function unsureHint(string $field): Closure
    {
        return function (Get $get, ?Page $record) use ($field): ?string {
            $section = self::sectionFor($record, $get('id'));

            return in_array($field, $section->low_confidence_fields ?? [], true) ? 'AI unsure' : null;
        };
    }

    // ──────────────────────────────────────────────
    // 6. sectionFor()
    // ──────────────────────────────────────────────
    // Reads from the loaded relation, so a page with 15 sections does not
    // run 15 queries per field.
    public static function sectionFor(?Page $record, mixed $id): ?SectionModel
    {
        if ($record === null || $id === null) {
            return null;
        }

        return $record->sections->firstWhere('id', (int) $id);
    }
}
