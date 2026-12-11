<?php

/**
 * DeletePageAction
 *
 * The "Delete page" button, the same everywhere a page is listed or
 * reviewed: a red confirm step, then PageDeleter removes the page, its
 * sections and every screenshot and image of it.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. make() - the action, with a confirm modal and a success notice
 * ---------------------------------------------------------
 *
 * Used by: ReviewPage (header), PagesTable and PagesRelationManager (rows)
 *
 * @see App\Services\Pages\PageDeleter
 */

namespace App\Filament\Actions;

use App\Models\Page;
use App\Services\Pages\PageDeleter;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

class DeletePageAction
{
    // ──────────────────────────────────────────────
    // 1. make()
    // ──────────────────────────────────────────────
    // $after runs once the page is gone, for a screen that has to move on
    // (the review screen opens the next page). Tables just refresh.
    public static function make(?Closure $after = null): Action
    {
        return Action::make('deletePage')
            ->label('Delete page')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(fn (Page $record) => "Delete {$record->url}?")
            ->modalDescription('The page, its sections and all its screenshots and images are deleted for good. This cannot be undone. To keep it but hide it, reject it instead.')
            ->modalSubmitActionLabel('Delete page')
            ->action(function (Page $record) use ($after): void {
                app(PageDeleter::class)->delete($record);

                Notification::make()->success()->title('Page deleted.')->send();

                if ($after !== null) {
                    $after($record);
                }
            });
    }
}
