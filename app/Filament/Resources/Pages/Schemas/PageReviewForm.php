<?php

/**
 * PageReviewForm
 *
 * The review screen form (redone in spec 007): the screenshot with the
 * cut editor in a sticky left column, and on the right the page fields,
 * website fields and one small card per section (crop, type, name).
 * Fields the AI was unsure of get an "AI unsure" hint.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. configure()       - two columns: screenshot left, fields right
 * 2. pageFields()      - page name, type, description, read-only meta and OG image
 * 2a. pageNotes()      - cut-screenshot warning and retake reason above the page fields
 * 3. websiteFields()   - industry, styles, description (shared by all pages)
 *    websiteHint()     - names the fields auto-fill suggested (spec 006)
 * 4. sectionsField()   - one card per section: crop, type, name, buttons
 * 4a. rejectSectionAction() / restoreSectionAction() - saved at once
 * 4a2. deleteSectionAction() - delete a block that is not a section
 * 4b. retakeAction()   - Reject and retake: reason, then back to the queue
 * 5. unsureHint()      - marks a field the AI flagged as low confidence
 * 6. sectionFor()      - finds a section of the record by id
 * ---------------------------------------------------------
 *
 * @see App\Services\Review\PageReviewService::formState() - fills this form
 * @see resources/views/filament/review/*.blade.php         - the image views
 */

namespace App\Filament\Resources\Pages\Schemas;

use App\Enums\PageStatus;
use App\Exceptions\InvalidPageTransitionException;
use App\Exceptions\InvalidSectionCutsException;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Pages\Pages\ReviewPage;
use App\Filament\Support\TaxonomyOptions;
use App\Models\Page;
use App\Models\Section as SectionModel;
use App\Models\SectionType;
use App\Models\User;
use App\Services\Review\PageReviewService;
use App\Services\Review\SectionCutService;
use App\Support\PageTitle;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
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
        $readOnly = fn (?Page $record) => ! ($record?->status->tagsAreEditable() ?? false);

        return $schema
            ->columns(1)
            ->components([
                Grid::make(['default' => 1, 'lg' => 5])->schema([
                    // The screenshot is the main thing to look at, so it is
                    // wide and stays in view while the cards scroll.
                    Group::make([
                        View::make('filament.review.master-preview')
                            ->viewData(fn (?Page $record) => ['page' => $record]),
                    ])
                        ->columnSpan(['default' => 1, 'lg' => 3])
                        ->extraAttributes(['style' => 'position: sticky; top: 4.5rem; align-self: start']),
                    Group::make([
                        self::pageFields(),
                        self::websiteFields(),
                        self::sectionsField(),
                    ])
                        ->columnSpan(['default' => 1, 'lg' => 2])
                        ->disabled($readOnly),
                ]),
            ]);
    }

    // ──────────────────────────────────────────────
    // 2. pageFields()
    // ──────────────────────────────────────────────
    private static function pageNotes(?Page $record): ?string
    {
        $notes = array_filter([
            $record?->is_truncated ? 'Screenshot cut: this page is taller than the station shoots (40,000 px), so its bottom is missing on at least one device.' : null,
            $record?->retake_reason ? "Retaken because: {$record->retake_reason}" : null,
        ]);

        return $notes === [] ? null : implode(' ', $notes);
    }

    private static function pageFields(): Section
    {
        return Section::make('Page')
            // After a retake, the editor sees why it was asked for.
            // A page cut by the station's height limit is incomplete at the
            // bottom on at least one device, so the editor is warned.
            ->description(fn (?Page $record) => self::pageNotes($record))
            ->collapsible()
            ->columns(1)
            ->schema([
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
                // The site's own head tags, read-only (spec 006 US6).
                Section::make('Meta and social')
                    ->collapsible()
                    ->collapsed()
                    ->compact()
                    ->schema([
                        View::make('filament.review.page-meta')
                            ->viewData(fn (?Page $record) => ['page' => $record]),
                    ]),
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
            ->description(fn (?Page $record) => self::websiteHint($record))
            ->statePath('website')
            ->collapsible()
            ->columns(1)
            ->schema([
                Select::make('industry_id')
                    ->label('Main industry')
                    ->options(fn () => TaxonomyOptions::industries())
                    ->searchable()
                    // Typing a group name ("SaaS") lists that whole group.
                    ->getSearchResultsUsing(fn (?string $search) => TaxonomyOptions::searchIndustries($search))
                    ->required(),
                Select::make('secondary_industry_id')
                    ->label('Second industry')
                    ->options(fn () => TaxonomyOptions::industries())
                    ->searchable()
                    // Typing a group name ("SaaS") lists that whole group.
                    ->getSearchResultsUsing(fn (?string $search) => TaxonomyOptions::searchIndustries($search))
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

    // Auto-fill (spec 006) fills empty fields; the editor confirms them by
    // approving. Naming the suggested fields tells them what to check.
    private static function websiteHint(?Page $record): string
    {
        $base = 'Shared by every page of this website. A change here applies to all of them.';
        $labels = ['description' => 'description', 'industry' => 'main industry', 'second_industry' => 'second industry', 'styles' => 'styles'];
        $suggested = array_values(array_intersect_key($labels, array_flip((array) ($record?->website?->autofill['fields'] ?? []))));

        return $suggested === [] ? $base : $base.' Suggested by auto-fill, please check: '.implode(', ', $suggested).'.';
    }

    // ──────────────────────────────────────────────
    // 4a. rejectSectionAction() / restoreSectionAction()
    // ──────────────────────────────────────────────
    // A reason is required, so review:lessons can learn from it. Both are
    // saved at once and mirrored into the form state, so a later Save
    // writes the same thing back.
    private static function rejectSectionAction(): Action
    {
        return Action::make('rejectSection')
            ->label('Reject section')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->outlined()
            ->visible(fn (Get $get) => ! $get('is_hidden'))
            ->modalHeading('Reject this section')
            ->modalDescription('It stays off the public page. The reason helps the station cut and tag better next time.')
            ->schema([
                Textarea::make('reason')
                    ->label('Why reject it?')
                    ->placeholder('For example: a cookie banner, not a real section.')
                    ->rows(2)
                    ->maxLength(1000)
                    ->required(),
            ])
            ->modalSubmitActionLabel('Reject section')
            ->action(function (array $data, Get $get, Set $set, ?Page $record): void {
                if ($record === null) {
                    return;
                }

                try {
                    $section = app(PageReviewService::class)->rejectSection($record, (int) $get('id'), (string) $data['reason']);
                } catch (InvalidPageTransitionException $exception) {
                    Notification::make()->danger()->title('Could not reject the section')->body($exception->getMessage())->send();

                    return;
                }

                $set('is_hidden', true);
                $set('rejection_reason', $section->rejection_reason);
                Notification::make()->success()->title('Section rejected.')->send();
            });
    }

    // Delete, unlike Reject, removes the section on every device and
    // leaves its area uncovered (spec 007 follow-up). Only while in review,
    // because published pages already have images cut from it.
    private static function deleteSectionAction(): Action
    {
        return Action::make('deleteSection')
            ->label('Delete section')
            ->icon('heroicon-o-trash')
            ->color('gray')
            ->link()
            ->visible(fn (?Page $record) => $record?->status === PageStatus::InReview)
            ->requiresConfirmation()
            ->modalHeading('Delete this section?')
            ->modalDescription('It is removed on every device and its area is left without a section. Use Reject instead to keep it hidden with a reason.')
            ->modalSubmitActionLabel('Delete section')
            ->action(function (Get $get, ?Page $record, mixed $livewire): void {
                if ($record === null) {
                    return;
                }

                try {
                    app(SectionCutService::class)->deleteSection($record, (int) $get('id'), self::editor());
                } catch (InvalidSectionCutsException $exception) {
                    Notification::make()->danger()->title('Could not delete the section')->body($exception->getMessage())->send();

                    return;
                }

                if ($livewire instanceof ReviewPage) {
                    $livewire->sectionsChanged();
                }
                Notification::make()->success()->title('Section deleted.')->send();
            });
    }

    private static function editor(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    private static function restoreSectionAction(): Action
    {
        return Action::make('restoreSection')
            ->label('Restore')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('gray')
            ->visible(fn (Get $get) => (bool) $get('is_hidden'))
            ->action(function (Get $get, Set $set, ?Page $record): void {
                if ($record === null) {
                    return;
                }

                try {
                    app(PageReviewService::class)->restoreSection($record, (int) $get('id'));
                } catch (InvalidPageTransitionException $exception) {
                    Notification::make()->danger()->title('Could not restore the section')->body($exception->getMessage())->send();

                    return;
                }

                $set('is_hidden', false);
                $set('rejection_reason', null);
                Notification::make()->success()->title('Section restored.')->send();
            });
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
    // Sections come from the station. The editor fixes the type or rejects
    // one here; cuts are moved, added and removed on the screenshot (cut
    // editor). Styles, keywords and descriptions are not shown any more:
    // style belongs to the website, keywords come from capture (spec 007).
    private static function sectionsField(): Repeater
    {
        return Repeater::make('sections')
            ->label('Sections')
            ->addable(false)
            ->deletable(false)
            ->reorderable(false)
            ->collapsible()
            ->columns(1)
            // Untitled sections are labelled by their type, so the list reads
            // "Hero", "Pricing table" instead of a row of "Untitled".
            ->itemLabel(fn (array $state) => (trim((string) ($state['title'] ?? '')) ?: (SectionType::query()->whereKey($state['section_type_id'] ?? 0)->value('name') ?? 'Untitled section')).(($state['is_hidden'] ?? false) ? ' (rejected)' : ''))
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
                // rarely needed and must stay generic, never a brand name.
                TextInput::make('title')
                    ->label('Custom name (optional)')
                    ->placeholder('Uses the section type')
                    ->maxLength(255)
                    ->hint(self::unsureHint('title')),
                // Kept in the state so Save writes the reject state back as
                // it is; the buttons below change it.
                Hidden::make('is_hidden'),
                Hidden::make('rejection_reason'),
                Text::make(fn (Get $get): string => 'Rejected: '.($get('rejection_reason') ?: 'no reason given'))
                    ->color('danger')
                    ->visible(fn (Get $get) => (bool) $get('is_hidden'))
                    ->columnSpanFull(),
                // Only while sections can still change: a live page needs
                // Unpublish first (sectionsAreLocked).
                Actions::make([self::rejectSectionAction(), self::restoreSectionAction(), self::deleteSectionAction(), self::retakeAction()])
                    ->key('sectionActions')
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
