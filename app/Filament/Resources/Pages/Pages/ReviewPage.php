<?php

/**
 * ReviewPage
 *
 * The review screen for one page. The editor checks the cuts on the
 * master, fixes tags, then approves or rejects. All writes go through
 * PageReviewService, so the rules live in one place.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings                  - resource, title, "Publishing..." subheading
 * 2. mutateFormDataBeforeFill() - form state from the service
 * 3. handleRecordUpdate()       - save edits through the service
 * 4. getHeaderActions()         - View public page, Unpublish, Approve whole website, Delete page
 * 5. approveAction()            - sticky bar: save, approve, open the next page
 * 5a. nextPageAction()          - sticky bar: open the next page, approve nothing
 * 5b. approveWebsiteAction()    - save, then approve every ready page of the site
 * 6b. viewPublicAction()        - opens the live public page in a new tab
 * 6c. unpublishAction()         - takes a published page back to review
 * 7. getFormActions()           - the sticky bar
 * 7b. saveCuts()                - called by the cut editor on the screenshot
 * 7c. sectionsChanged()         - reload sections after cuts or a delete
 * 8. reviewer()                 - the signed-in admin user
 * 9. goToNext()                 - next page in review, or the list
 * ---------------------------------------------------------
 *
 * @see App\Services\Review\PageReviewService               - save, approve, reject
 * @see App\Services\Review\SectionCutService               - cut lines
 * @see App\Filament\Resources\Pages\Schemas\PageReviewForm - the form
 */

namespace App\Filament\Resources\Pages\Pages;

use App\Enums\Device;
use App\Enums\PageStatus;
use App\Exceptions\InvalidPageTransitionException;
use App\Exceptions\InvalidSectionCutsException;
use App\Filament\Actions\DeletePageAction;
use App\Filament\Resources\Pages\PageResource;
use App\Http\Presenters\PageCardPresenter;
use App\Models\Page;
use App\Models\User;
use App\Services\Review\PageReviewService;
use App\Services\Review\SectionCutService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property Page $record
 */
class ReviewPage extends EditRecord
{
    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    protected static string $resource = PageResource::class;

    // Approve and next stays at the bottom of the screen while the editor
    // scrolls the sections (spec 007).
    public static bool $formActionsAreSticky = true;

    public function getTitle(): string|Htmlable
    {
        // "Review Acme home page" reads better than "Review Acme /". After
        // review the same screen is for edits, so the verb changes.
        $page = $this->record->path === '/' ? 'home page' : $this->record->path;
        $verb = $this->record->status === PageStatus::InReview ? 'Review' : 'Edit';

        return "{$verb} {$this->record->website->name} {$page}";
    }

    // Between approve and live, so an approved page never looks stuck.
    public function getSubheading(): string|Htmlable|null
    {
        if ($this->record->status !== PageStatus::Approved) {
            return null;
        }

        return $this->record->isPublishing()
            ? 'Publishing... making the public images, usually 2 to 5 minutes.'
            : "Publish failed: {$this->record->failure_message}";
    }

    // ──────────────────────────────────────────────
    // 2. mutateFormDataBeforeFill()
    // ──────────────────────────────────────────────
    // The form is not the raw page row: it nests website and section data,
    // so the service builds it.
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return app(PageReviewService::class)->formState($this->record);
    }

    // ──────────────────────────────────────────────
    // 3. handleRecordUpdate()
    // ──────────────────────────────────────────────
    /** @param Page $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        // Website fields are shared by all pages and editable from any of
        // them (spec 004), so they are always saved.
        app(PageReviewService::class)->saveEdits($record, $data, includeWebsite: true);

        // Reload so the boxes and hints show the saved values.
        return $record->refresh()->load(['sections', 'captures']);
    }

    // ──────────────────────────────────────────────
    // 4. getHeaderActions()
    // ──────────────────────────────────────────────
    protected function getHeaderActions(): array
    {
        return [
            $this->viewPublicAction(),
            $this->unpublishAction(),
            $this->approveWebsiteAction(),
            // After a delete the page is gone, so the screen moves on to
            // the next page in review, or the list when there is none.
            DeletePageAction::make(fn () => $this->goToNext())->record($this->record),
        ];
    }

    // ──────────────────────────────────────────────
    // 5. approveAction()
    // ──────────────────────────────────────────────
    // Approve saves the form first, so an editor who fixed a type and hit
    // Approve does not lose the fix. Publishing then runs in the queue,
    // and the next page in review opens at once (spec 007).
    public function approveAction(): Action
    {
        return Action::make('approve')
            ->label('Approve and next')
            ->icon('heroicon-o-check')
            ->color('primary')
            ->keyBindings(['mod+enter'])
            ->action(function (): void {
                $this->save(shouldRedirect: false, shouldSendSavedNotification: false);

                try {
                    app(PageReviewService::class)->approve($this->record, $this->reviewer());
                } catch (InvalidPageTransitionException $exception) {
                    Notification::make()->danger()->title('Could not approve')->body($exception->getMessage())->send();

                    return;
                }

                Notification::make()->success()->title('Approved. Publishing has started.')->send();
                $this->goToNext();
            });
    }

    // ──────────────────────────────────────────────
    // 5a. nextPageAction()
    // ──────────────────────────────────────────────
    // Skips this page without approving it. Unsaved edits are lost, the
    // same as leaving with Cancel.
    public function nextPageAction(): Action
    {
        return Action::make('nextPage')
            ->label('Next page')
            ->icon('heroicon-o-arrow-right')
            ->color('gray')
            ->action(fn () => $this->goToNext());
    }

    // ──────────────────────────────────────────────
    // 5b. approveWebsiteAction()
    // ──────────────────────────────────────────────
    // One click for a website the editor trusts: this page's edits are
    // saved first, then every page in review that has a page type is
    // approved. Pages without one are listed so nothing is lost silently.
    private function approveWebsiteAction(): Action
    {
        $website = $this->record->website;
        $inReview = fn () => $website->pages()->where('status', PageStatus::InReview)->count();

        return Action::make('approveWebsite')
            ->label(fn () => "Approve whole website ({$inReview()})")
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading(fn () => "Approve all {$website->name} pages in review?")
            ->modalDescription('Each page is published with its current tags. Pages without a page type are skipped.')
            ->visible(fn () => $this->record->status === PageStatus::InReview && $inReview() > 1)
            ->action(function (): void {
                $this->save(shouldRedirect: false, shouldSendSavedNotification: false);

                try {
                    $result = app(PageReviewService::class)->approveWebsite($this->record->website->refresh(), $this->reviewer());
                } catch (InvalidPageTransitionException $exception) {
                    Notification::make()->danger()->title('Could not approve the website')->body($exception->getMessage())->send();

                    return;
                }

                $notification = Notification::make()->success()->title("Approved {$result['approved']} pages. Publishing has started.");
                if ($result['skipped'] !== []) {
                    $notification->warning()->body('Skipped (no page type): '.implode(', ', $result['skipped']));
                }
                $notification->send();

                $this->redirect(PageResource::getUrl('index'));
            });
    }

    // ──────────────────────────────────────────────
    // 6b. viewPublicAction()
    // ──────────────────────────────────────────────
    // Only when a visitor can actually see the page: published, and its
    // website published too. Otherwise the link would be a 404.
    private function viewPublicAction(): Action
    {
        return Action::make('viewPublic')
            ->label('View public page')
            ->icon('heroicon-o-arrow-top-right-on-square')
            ->color('gray')
            ->url(fn () => PageCardPresenter::url($this->record), shouldOpenInNewTab: true)
            ->visible(fn () => Page::query()->publiclyVisible()->whereKey($this->record->id)->exists());
    }

    // ──────────────────────────────────────────────
    // 6c. unpublishAction()
    // ──────────────────────────────────────────────
    // Back to review, not deleted: the editor can fix tags and approve
    // again. The page stays on this screen so they can do that now.
    private function unpublishAction(): Action
    {
        return Action::make('unpublish')
            ->label('Unpublish')
            ->color('danger')
            ->outlined()
            ->requiresConfirmation()
            ->modalHeading('Unpublish this page?')
            ->modalDescription('It disappears from the public site and goes back to review. You can approve it again later.')
            ->visible(fn () => $this->record->status === PageStatus::Published)
            ->action(function (): void {
                try {
                    app(PageReviewService::class)->unpublish($this->record);
                } catch (InvalidPageTransitionException $exception) {
                    Notification::make()->danger()->title('Could not unpublish')->body($exception->getMessage())->send();

                    return;
                }

                Notification::make()->success()->title('Unpublished. The page is back in review.')->send();
                $this->redirect(PageResource::getUrl('review', ['record' => $this->record]));
            });
    }

    // ──────────────────────────────────────────────
    // 7. getFormActions()
    // ──────────────────────────────────────────────
    // The sticky bar. In review: Approve and next, Save, Next page. Tags
    // stay editable after review, so approved and published pages keep a
    // Save button. Only a page still being captured is read-only.
    protected function getFormActions(): array
    {
        if (! $this->record->status->tagsAreEditable()) {
            return [$this->getCancelFormAction()->label('Back')];
        }

        if ($this->record->status === PageStatus::InReview) {
            return [
                $this->approveAction(),
                $this->getSaveFormAction()->label('Save')->color('gray'),
                $this->nextPageAction(),
            ];
        }

        return [
            $this->getSaveFormAction()->label('Save changes'),
            $this->getCancelFormAction(),
        ];
    }

    // ──────────────────────────────────────────────
    // 7b. saveCuts()
    // ──────────────────────────────────────────────
    // Called from the cut editor with the sections of one device, top to
    // bottom, and the ids it removed on purpose. Returns true when saved,
    // so the editor leaves edit mode. Unsaved edits in the form are kept
    // for sections that still exist.
    /**
     * @param  array<mixed>  $sections
     * @param  array<mixed>  $removed
     */
    public function saveCuts(string $device, array $sections, array $removed = []): bool
    {
        $deviceCase = Device::tryFrom($device);
        if ($deviceCase === null) {
            return false;
        }

        try {
            $result = app(SectionCutService::class)->apply($this->record, $deviceCase, $sections, $this->reviewer(), $removed);
        } catch (InvalidSectionCutsException $exception) {
            Notification::make()->danger()->title('Could not save the cuts')->body($exception->getMessage())->send();

            return false;
        }

        $this->sectionsChanged();

        $changes = array_filter([
            $result['moved'] ? "{$result['moved']} moved" : null,
            $result['split'] ? "{$result['split']} split" : null,
            $result['added'] ? "{$result['added']} added" : null,
            $result['merged'] ? "{$result['merged']} merged" : null,
            $result['removed'] ? "{$result['removed']} removed" : null,
        ]);
        Notification::make()->success()->title('Cuts saved.')->body($changes === [] ? 'Nothing changed.' : 'Sections: '.implode(', ', $changes).'.')->send();

        return true;
    }

    // After cuts are saved or a section is deleted from its card: the
    // screenshot and the cards are rebuilt from the database.
    public function sectionsChanged(): void
    {
        $this->record->refresh()->load(['sections', 'captures']);
        $this->refillSections();
    }

    // The repeater is rebuilt from the database, then each section that
    // was already in the form gets its current (maybe unsaved) values back.
    private function refillSections(): void
    {
        $items = $this->data['sections'] ?? [];
        $inForm = collect(is_array($items) ? array_values(array_filter($items, 'is_array')) : [])
            ->keyBy(fn (array $item) => (int) ($item['id'] ?? 0));

        $sections = array_map(
            fn (array $item) => $inForm->has($item['id']) ? [...$item, ...$inForm->get($item['id']), 'id' => $item['id']] : $item,
            app(PageReviewService::class)->formState($this->record)['sections'],
        );

        $this->form->fill([...$this->data ?? [], 'sections' => $sections]);
    }

    // ──────────────────────────────────────────────
    // 8. reviewer()
    // ──────────────────────────────────────────────
    private function reviewer(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    // ──────────────────────────────────────────────
    // 9. goToNext()
    // ──────────────────────────────────────────────
    private function goToNext(): void
    {
        $next = app(PageReviewService::class)->nextInReview($this->record);

        $this->redirect($next === null
            ? PageResource::getUrl('index')
            : PageResource::getUrl('review', ['record' => $next]));
    }
}
