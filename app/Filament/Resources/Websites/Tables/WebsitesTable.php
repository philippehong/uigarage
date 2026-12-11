<?php

/**
 * WebsitesTable
 *
 * The website list: name, domain, status, page count. Newest first so an
 * editor sees what they just added.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. configure()             - columns, status filter, actions (incl. Delete website)
 * 2. approvePagesAction()    - approve every ready page in review (spec 004)
 * 3. findNewPagesAction()    - send the website back to capture its new menu pages
 * ---------------------------------------------------------
 *
 * @see App\Services\Review\PageReviewService::approveWebsite() - the rules
 */

namespace App\Filament\Resources\Websites\Tables;

use App\Enums\PageStatus;
use App\Enums\WebsiteStatus;
use App\Exceptions\InvalidPageTransitionException;
use App\Filament\Actions\DeleteWebsiteAction;
use App\Models\User;
use App\Models\Website;
use App\Services\Review\PageReviewService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class WebsitesTable
{
    // ──────────────────────────────────────────────
    // 1. configure()
    // ──────────────────────────────────────────────
    // No bulk delete: removing a website removes its captures, so it stays
    // a deliberate, one-at-a-time action for later.
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('domain')->searchable(),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (WebsiteStatus $state) => $state->label())
                    ->color(fn (WebsiteStatus $state) => $state->color()),
                TextColumn::make('pages_count')->counts('pages')->label('Pages'),
                TextColumn::make('in_review_count')
                    ->counts(['pages as in_review_count' => fn ($query) => $query->where('status', PageStatus::InReview)])
                    ->label('In review'),
                TextColumn::make('created_at')->label('Added')->since()->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->options(
                    collect(WebsiteStatus::cases())->mapWithKeys(fn (WebsiteStatus $status) => [$status->value => $status->label()])->all(),
                ),
            ])
            ->recordActions([
                self::approvePagesAction(),
                self::findNewPagesAction(),
                EditAction::make(),
                DeleteWebsiteAction::make(),
            ]);
    }

    // ──────────────────────────────────────────────
    // 2. approvePagesAction()
    // ──────────────────────────────────────────────
    // Same rules as the button on the review screen: the website needs its
    // industry and each page its page type; other pages are skipped.
    private static function approvePagesAction(): Action
    {
        return Action::make('approvePages')
            ->label('Approve all')
            ->icon('heroicon-o-check-circle')
            ->requiresConfirmation()
            ->modalHeading(fn (Website $record) => "Approve all {$record->name} pages in review?")
            ->modalDescription('Each page is published with its current tags. Pages without a page type are skipped.')
            ->visible(fn (Website $record) => $record->pages()->where('status', PageStatus::InReview)->exists())
            ->action(function (Website $record): void {
                /** @var User $reviewer */
                $reviewer = auth()->user();

                try {
                    $result = app(PageReviewService::class)->approveWebsite($record, $reviewer);
                } catch (InvalidPageTransitionException $exception) {
                    Notification::make()->danger()->title('Could not approve the website')->body($exception->getMessage())->send();

                    return;
                }

                $notification = Notification::make()->success()->title("Approved {$result['approved']} pages. Publishing has started.");
                if ($result['skipped'] !== []) {
                    $notification->warning()->body('Skipped (no page type): '.implode(', ', $result['skipped']));
                }
                $notification->send();
            });
    }

    // ──────────────────────────────────────────────
    // 3. findNewPagesAction()
    // ──────────────────────────────────────────────
    // The station only takes menu pages on a first capture. This sends a
    // known website back so it captures the menu pages we do not have.
    private static function findNewPagesAction(): Action
    {
        return Action::make('findNewPages')
            ->label('Find new pages')
            ->icon('heroicon-o-magnifying-glass-plus')
            ->requiresConfirmation()
            ->modalHeading(fn (Website $record) => "Find new {$record->name} pages?")
            ->modalDescription('The station reads the main navigation again and captures the pages we do not have yet. Pages already in the library are not touched.')
            ->visible(fn (Website $record) => ! in_array($record->status, [WebsiteStatus::Queued, WebsiteStatus::Capturing], true))
            ->action(function (Website $record): void {
                try {
                    app(PageReviewService::class)->findNewPages($record);
                } catch (InvalidPageTransitionException $exception) {
                    Notification::make()->danger()->title('Could not queue the website')->body($exception->getMessage())->send();

                    return;
                }

                Notification::make()->success()->title("{$record->name} is queued. The station will look for new pages.")->send();
            });
    }
}
