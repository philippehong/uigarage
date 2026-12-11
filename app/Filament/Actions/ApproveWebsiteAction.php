<?php

/**
 * ApproveWebsiteAction
 *
 * "Approve all pages": approves every page of one website that is waiting
 * in review, in one click (spec 004, US1). Used on the website edit page
 * and as a row action in the websites table.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. make()          - the Filament action
 * 2. inReviewCount() - how many pages wait, for the label and visibility
 * ---------------------------------------------------------
 *
 * @see App\Services\Review\PageReviewService::approveWebsite()
 */

namespace App\Filament\Actions;

use App\Enums\PageStatus;
use App\Models\User;
use App\Models\Website;
use App\Services\Review\PageReviewService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;

class ApproveWebsiteAction
{
    // ──────────────────────────────────────────────
    // 1. make()
    // ──────────────────────────────────────────────
    // Hidden when nothing waits in review. The confirmation names the
    // count, because approving starts publishing, which is not undone in
    // one click.
    public static function make(): Action
    {
        return Action::make('approveWebsite')
            ->label(fn (Website $record) => 'Approve all pages ('.self::inReviewCount($record).')')
            ->icon('heroicon-o-check-badge')
            ->color('primary')
            ->visible(fn (Website $record) => self::inReviewCount($record) > 0)
            ->requiresConfirmation()
            ->modalHeading('Approve all pages in review?')
            ->modalDescription(fn (Website $record) => 'This approves '.self::inReviewCount($record).' page(s) of '.$record->name.'. Pages without a page type are skipped. Images are built in the background.')
            ->action(function (Website $record): void {
                $user = Auth::user();
                abort_unless($user instanceof User, 403);

                $result = app(PageReviewService::class)->approveWebsite($record, $user);

                $notification = Notification::make()->title($result->summary());
                ($result->missingIndustry || $result->approved === [] ? $notification->warning() : $notification->success())->send();
            });
    }

    // ──────────────────────────────────────────────
    // 2. inReviewCount()
    // ──────────────────────────────────────────────
    // The websites table preloads the count as pages_in_review_count, so a
    // list of 50 sites does not run 150 count queries.
    public static function inReviewCount(Website $website): int
    {
        $preloaded = $website->getAttribute('pages_in_review_count');

        return $preloaded !== null
            ? (int) $preloaded
            : $website->pages()->where('status', PageStatus::InReview)->count();
    }
}
