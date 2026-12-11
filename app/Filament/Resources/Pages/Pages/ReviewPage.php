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
 * 1. Settings                  - resource and title
 * 2. mutateFormDataBeforeFill() - form state from the service
 * 3. handleRecordUpdate()       - save edits through the service
 * 4. getHeaderActions()         - Reject, Approve, Approve whole website
 * 5. approveAction()            - save, then approve
 * 5b. approveWebsiteAction()    - save, then approve every ready page of the site
 * 6. rejectAction()             - reason modal, then reject
 * 7. getFormActions()           - Save only while in review
 * 8. reviewer()                 - the signed-in admin user
 * ---------------------------------------------------------
 *
 * @see App\Services\Review\PageReviewService               - save, approve, reject
 * @see App\Filament\Resources\Pages\Schemas\PageReviewForm - the form
 */

namespace App\Filament\Resources\Pages\Pages;

use App\Enums\PageStatus;
use App\Exceptions\InvalidPageTransitionException;
use App\Filament\Resources\Pages\PageResource;
use App\Models\Page;
use App\Models\User;
use App\Services\Review\PageReviewService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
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

    public function getTitle(): string|Htmlable
    {
        // "Review Acme home page" reads better than "Review Acme /".
        $page = $this->record->path === '/' ? 'home page' : $this->record->path;

        return "Review {$this->record->website->name} {$page}";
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
            $this->rejectAction(),
            $this->approveWebsiteAction(),
            $this->approveAction(),
        ];
    }

    // ──────────────────────────────────────────────
    // 5. approveAction()
    // ──────────────────────────────────────────────
    // Approve saves the form first, so an editor who fixed a tag and hit
    // Approve does not lose the fix. Publishing then runs in the queue.
    private function approveAction(): Action
    {
        return Action::make('approve')
            ->label('Approve and publish')
            ->color('primary')
            ->requiresConfirmation()
            ->modalDescription('Images are built in the background. The page goes live once they are ready.')
            ->visible(fn () => $this->record->status === PageStatus::InReview)
            ->action(function (): void {
                $this->save(shouldRedirect: false, shouldSendSavedNotification: false);

                try {
                    app(PageReviewService::class)->approve($this->record, $this->reviewer());
                } catch (InvalidPageTransitionException $exception) {
                    Notification::make()->danger()->title('Could not approve')->body($exception->getMessage())->send();

                    return;
                }

                Notification::make()->success()->title('Approved. Publishing has started.')->send();
                $this->redirect(PageResource::getUrl('index'));
            });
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
    // 6. rejectAction()
    // ──────────────────────────────────────────────
    // A reason is required, so the station side can learn what went wrong.
    private function rejectAction(): Action
    {
        return Action::make('reject')
            ->label('Reject')
            ->color('danger')
            ->outlined()
            ->visible(fn () => $this->record->status === PageStatus::InReview)
            ->schema([
                Textarea::make('reason')
                    ->label('Why is this page rejected?')
                    ->required()
                    ->maxLength(1000),
            ])
            ->action(function (array $data): void {
                try {
                    app(PageReviewService::class)->reject($this->record, $this->reviewer(), (string) $data['reason']);
                } catch (InvalidPageTransitionException $exception) {
                    Notification::make()->danger()->title('Could not reject')->body($exception->getMessage())->send();

                    return;
                }

                Notification::make()->success()->title('Page rejected.')->send();
                $this->redirect(PageResource::getUrl('index'));
            });
    }

    // ──────────────────────────────────────────────
    // 7. getFormActions()
    // ──────────────────────────────────────────────
    // A page that left review is read-only, so it has no Save button.
    protected function getFormActions(): array
    {
        if ($this->record->status !== PageStatus::InReview) {
            return [$this->getCancelFormAction()->label('Back')];
        }

        return [
            $this->getSaveFormAction()->label('Save edits'),
            $this->getCancelFormAction(),
        ];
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
}
