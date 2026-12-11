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
 * 3. websiteFields()   - industry, styles, description (shared by all pages)
 * 4. sectionsField()   - one repeater item per section, no add or delete;
 *                        a section can be rejected with a reason
 * 4b. retakeAction()   - Reject and retake: reason, then back to the queue
 * 5. unsureHint()      - marks a field the AI flagged as low confidence
 * 5b. inheritedStyles() - the website styles an empty section field uses
 * 6. sectionFor()      - finds a section of the record by id
 * ---------------------------------------------------------
 *
 * @see App\Services\Review\PageReviewService::formState() - fills this form
 * @see resources/views/filament/review/*.blade.php         - the image views
 */

namespace App\Filament\Resources\Pages\Schemas;

use App\Enums\PageStatus;
use App\Exceptions\InvalidPageTransitionException;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Support\TaxonomyOptions;
use App\Models\Page;
use App\Models\Section as SectionModel;
use App\Models\SectionType;
use App\Services\Review\PageReviewService;
use App\Support\PageTitle;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Livewire\Component;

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
                ])->disabled(fn (?Page $record) => ! ($record?->status->tagsAreEditable() ?? false)),
            ]);
    }

    // ──────────────────────────────────────────────
    // 2. pageFields()
    // ──────────────────────────────────────────────
    private static function pageFields(): Section
    {
        return Section::make('Page')
            // After a retake, the editor sees why it was asked for.
            ->description(fn (?Page $record) => $record?->retake_reason ? "Retaken because: {$record->retake_reason}" : null)
            ->columns(2)
            ->schema([
                View::make('filament.review.master-preview')
                    ->viewData(fn (?Page $record) => ['page' => $record])
                    ->columnSpanFull(),
                // Our own name for the page. Empty means the default built
                // from the URL; the site's own title is shown as a hint.
                TextInput::make('title')
                    ->label('Page name')
                    ->maxLength(255)
                    ->placeholder(fn (?Page $record) => $record ? PageTitle::for($record) : null)
                    ->helperText(fn (?Page $record) => $record?->original_title ? "Site's own title: {$record->original_title}" : null)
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
    // Website fields are shown on every page and shared by all of them:
    // style belongs to the whole website and applies to every section that
    // has no style of its own (spec 004).
    private static function websiteFields(): Section
    {
        return Section::make('Website')
            ->description('Shared by every page of this website. A change here applies to all of them.')
            ->statePath('website')
            ->columns(2)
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
                    ->helperText('Mix as many as fit, for example Modern, Tech and Retro.')
                    ->options(fn () => TaxonomyOptions::styles())
                    ->multiple()
                    ->maxItems(PageReviewService::MAX_WEBSITE_STYLES),
                Textarea::make('description')
                    ->label('Website description')
                    ->rows(3)
                    ->maxLength(2000),
            ]);
    }

    // ──────────────────────────────────────────────
    // 4b. retakeAction()
    // ──────────────────────────────────────────────
    // One click for a section that came out wrong in the screenshot (a
    // video still loading, a banner on top): the editor types why, and
    // the page goes back to the capture queue. The station can only
    // capture whole pages, so the modal says what the editor loses.
    // After it, the page leaves review until the new
    // capture arrives, so the editor goes back to the list.
    private static function retakeAction(): Action
    {
        return Action::make('retakeScreenshot')
            ->label('Reject and retake')
            ->icon('heroicon-o-camera')
            ->color('gray')
            ->modalHeading('Reject and retake the screenshot')
            ->modalDescription(fn (Get $get): string => 'The station captures the whole page again and splits it into new sections. Edits and other rejections on this page are replaced.'
                .(filled($get('rejection_reason')) ? " Reason: {$get('rejection_reason')}" : ''))
            // Asked once only: when the editor already rejected this section
            // and wrote why, that reason is used and the modal just confirms.
            ->schema(fn (Get $get): array => filled($get('rejection_reason')) ? [] : [
                Textarea::make('reason')
                    ->label('Why retake it?')
                    ->placeholder('For example: the video had not loaded yet.')
                    ->rows(2)
                    ->maxLength(1000)
                    ->required(),
            ])
            ->modalSubmitActionLabel('Add to the queue')
            ->action(function (array $data, Get $get, ?Page $record, Component $livewire): void {
                if ($record === null) {
                    return;
                }

                try {
                    app(PageReviewService::class)->retake($record, (int) $get('id') ?: null, trim((string) ($data['reason'] ?? '')) ?: (string) $get('rejection_reason'));
                } catch (InvalidPageTransitionException $exception) {
                    Notification::make()->danger()->title('Could not retake the screenshot')->body($exception->getMessage())->send();

                    return;
                }

                Notification::make()->success()->title('Queued for a new screenshot. The page comes back to review after the next capture.')->send();
                $livewire->redirect(PageResource::getUrl('index'));
            });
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
            ->itemLabel(fn (array $state) => (trim((string) ($state['title'] ?? '')) ?: (SectionType::query()->whereKey($state['section_type_id'] ?? 0)->value('name') ?? 'Untitled section')).(($state['is_hidden'] ?? false) ? ' (rejected)' : ''))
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
                // Sections are named by their type ("Hero"). A custom name is
                // rarely needed and must stay generic, never a brand name,
                // so it can be reused as a filter later.
                TextInput::make('title')
                    ->label('Custom name (optional)')
                    ->placeholder('Uses the section type, for example Hero')
                    ->helperText('Keep it generic, for example "Product walkthrough", not "GitHub Platform".')
                    ->maxLength(255)
                    ->hint(self::unsureHint('title')),
                Select::make('styles')
                    ->label('Section styles')
                    ->helperText('Leave empty to use the website styles.')
                    // Shows what an empty field means right now, read from
                    // the Website fields above (two levels up from an item).
                    ->placeholder(fn (Get $get) => self::inheritedStyles($get('../../website.styles')))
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
                // Rejecting keeps the section out of the public page and
                // records why, so the tagger can learn (review:lessons).
                Toggle::make('is_hidden')
                    ->label('Reject this section')
                    ->helperText(fn (?Page $record) => ($record?->status->sectionsAreLocked() ?? false)
                        ? 'This page is live. Unpublish it first to reject or restore a section.'
                        : 'Rejected sections are never published.')
                    ->disabled(fn (?Page $record) => $record?->status->sectionsAreLocked() ?? false)
                    ->live(),
                Textarea::make('rejection_reason')
                    ->label('Why is this section rejected?')
                    ->placeholder('For example: this is two sections, the cut should be at the logos.')
                    ->rows(2)
                    ->maxLength(1000)
                    ->visible(fn (Get $get) => (bool) $get('is_hidden'))
                    ->required(fn (Get $get) => (bool) $get('is_hidden'))
                    ->columnSpanFull(),
                // On every section of a page in review or rejected; a live
                // page needs Unpublish first.
                Actions::make([self::retakeAction()])
                    ->key('retake')
                    ->visible(fn (?Page $record) => in_array($record?->status, [PageStatus::InReview, PageStatus::Rejected], true))
                    ->columnSpanFull(),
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
    // 5b. inheritedStyles()
    // ──────────────────────────────────────────────
    // "Website styles: Modern, Tech" from the selected style ids.
    public static function inheritedStyles(mixed $styleIds): string
    {
        $names = array_values(array_intersect_key(
            TaxonomyOptions::styles(),
            array_flip(array_map('intval', is_array($styleIds) ? $styleIds : [])),
        ));

        return $names === [] ? 'No website styles yet' : 'Website styles: '.implode(', ', $names);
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
