<?php

/**
 * DeleteWebsiteAction
 *
 * The "Delete website" button on the Websites list and the website edit
 * page. The confirm step says how many pages go with it and asks for the
 * domain to be typed, because nothing can be brought back.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. make() - the action, with its typed-domain confirm step
 * ---------------------------------------------------------
 *
 * @see App\Services\Websites\WebsiteDeleter - does the delete
 */

namespace App\Filament\Actions;

use App\Exceptions\InvalidPageTransitionException;
use App\Models\Website;
use App\Services\Websites\WebsiteDeleter;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Support\Str;

class DeleteWebsiteAction
{
    // ──────────────────────────────────────────────
    // 1. make()
    // ──────────────────────────────────────────────
    // $after runs once the website is gone, for the edit page, which has
    // to leave. The list just refreshes.
    public static function make(?Closure $after = null): Action
    {
        return Action::make('deleteWebsite')
            ->label('Delete website')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->modalIcon('heroicon-o-trash')
            ->modalHeading(fn (Website $record) => "Delete {$record->domain}?")
            ->modalDescription(function (Website $record): string {
                $pages = $record->pages()->count();

                return "This deletes the website and its {$pages} ".Str::plural('page', $pages).', with every section, screenshot, image and its style guide. It cannot be undone.';
            })
            ->schema(fn (Website $record) => [
                TextInput::make('domain')
                    ->label("Type {$record->domain} to confirm")
                    ->required()
                    ->in([$record->domain])
                    ->validationMessages(['in' => "Type {$record->domain} exactly."])
                    ->autocomplete(false),
            ])
            ->modalSubmitActionLabel('Delete website')
            ->action(function (Website $record) use ($after): void {
                try {
                    $pages = app(WebsiteDeleter::class)->delete($record);
                } catch (InvalidPageTransitionException $exception) {
                    Notification::make()->danger()->title('Not deleted')->body($exception->getMessage())->send();

                    return;
                }

                Notification::make()->success()->title("{$record->domain} deleted with {$pages} ".Str::plural('page', $pages).'.')->send();

                if ($after !== null) {
                    $after($record);
                }
            });
    }
}
