<?php

/**
 * DeleteTermAction
 *
 * The "Delete" row action for every category list. The dialog says how
 * many pages, websites or sections use the value and lets the editor move
 * them to another value first. Values the station needs, and groups that
 * still hold values, explain why they cannot go instead of deleting.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. make()                - the action, admins only
 * 2. description()         - usage count or refusal reason for the dialog
 * 3. replacementOptions()  - other values of the same kind, grouped
 * 4. unitFor()             - "page", "website", "section" for the count
 * ---------------------------------------------------------
 *
 * @see App\Services\Taxonomy\TermDeleter - does the moving and deleting
 */

namespace App\Filament\Actions;

use App\Enums\UserRole;
use App\Exceptions\TaxonomyTermException;
use App\Filament\Support\TaxonomyOptions;
use App\Models\Industry;
use App\Models\Keyword;
use App\Models\PageType;
use App\Models\SectionType;
use App\Models\SectionTypeGroup;
use App\Models\Style;
use App\Models\User;
use App\Services\Taxonomy\TermDeleter;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class DeleteTermAction
{
    // ──────────────────────────────────────────────
    // 1. make()
    // ──────────────────────────────────────────────
    // Editors can add, rename and reorder values. Deleting changes tags on
    // published pages, so it is for admins only.
    public static function make(): Action
    {
        return Action::make('deleteTerm')
            ->label('Delete')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->visible(function (): bool {
                $user = Auth::user();

                return $user instanceof User && $user->role === UserRole::Admin;
            })
            ->modalIcon('heroicon-o-trash')
            ->modalHeading(fn (Model $record) => 'Delete "'.$record->getAttribute('name').'"?')
            ->modalDescription(fn (Model $record) => self::description($record))
            // A refused value gets a dialog with only a Close button.
            ->modalSubmitAction(fn (Model $record, $action) => app(TermDeleter::class)->refusal($record) === null ? $action : false)
            ->modalSubmitActionLabel('Delete')
            ->schema(function (Model $record): array {
                $deleter = app(TermDeleter::class);
                if ($deleter->refusal($record) !== null || $deleter->usageCount($record) === 0 || $record instanceof SectionTypeGroup) {
                    return [];
                }

                $select = Select::make('replacement_id')
                    ->label('Move them to')
                    ->required($deleter->needsReplacement($record))
                    ->placeholder($deleter->needsReplacement($record) ? 'Pick a value' : 'Leave them without one')
                    ->searchable();

                // Keywords run into the thousands, so they are searched on
                // the server instead of sent as one long list.
                if ($record instanceof Keyword) {
                    return [$select->getSearchResultsUsing(fn (?string $search) => Keyword::query()
                        ->whereKeyNot($record->getKey())
                        ->where('name', 'like', '%'.trim((string) $search).'%')
                        ->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                        ->getOptionLabelUsing(fn ($value) => Keyword::query()->whereKey($value)->value('name'))];
                }

                return [$select->options(self::replacementOptions($record))];
            })
            ->action(function (Model $record, array $data): void {
                // A missing replacement id (deleted meanwhile) falls back to
                // "none", which TermDeleter refuses where one is required.
                $replacement = filled($data['replacement_id'] ?? null)
                    ? $record::query()->whereKey($data['replacement_id'])->first()
                    : null;

                try {
                    app(TermDeleter::class)->delete($record, $replacement);
                } catch (TaxonomyTermException $exception) {
                    Notification::make()->danger()->title('Not deleted')->body($exception->getMessage())->send();

                    return;
                }

                $name = (string) $record->getAttribute('name');
                $body = $replacement !== null ? 'Everything that used it now uses "'.$replacement->getAttribute('name').'".' : null;
                Notification::make()->success()->title("\"{$name}\" deleted")->body($body)->send();
            });
    }

    // ──────────────────────────────────────────────
    // 2. description()
    // ──────────────────────────────────────────────
    private static function description(Model $record): string
    {
        $deleter = app(TermDeleter::class);
        $reason = $deleter->refusal($record);
        if ($reason !== null) {
            return $reason;
        }

        $count = $deleter->usageCount($record);
        if ($count === 0) {
            return 'Nothing uses this value. It cannot be undone.';
        }

        $unit = $record instanceof Style ? 'sections and websites' : Str::plural(self::unitFor($record), $count);
        $then = $deleter->needsReplacement($record)
            ? 'Pick the type they move to.'
            : 'Pick a value to move them to, or leave them without one.';

        return "Used by {$count} {$unit}. {$then} It cannot be undone.";
    }

    // ──────────────────────────────────────────────
    // 3. replacementOptions()
    // ──────────────────────────────────────────────
    // The same lists the review screen uses, minus the value being deleted.
    // An industry group can only be replaced by another group, a child
    // industry only by another child.
    /** @return array<int|string, mixed> */
    private static function replacementOptions(Model $record): array
    {
        $options = match (true) {
            $record instanceof SectionType => TaxonomyOptions::sectionTypes(),
            $record instanceof Industry && $record->parent_id === null => Industry::query()->whereNull('parent_id')->orderBy('name')->pluck('name', 'id')->all(),
            $record instanceof Industry => TaxonomyOptions::industries(),
            $record instanceof Style => TaxonomyOptions::styles(),
            $record instanceof PageType => TaxonomyOptions::pageTypes(),
            default => [],
        };

        return self::withoutId($options, (int) $record->getKey());
    }

    /**
     * Removes one id from a flat or grouped option list.
     *
     * @param  array<int|string, mixed>  $options
     * @return array<int|string, mixed>
     */
    private static function withoutId(array $options, int $id): array
    {
        $clean = [];
        foreach ($options as $key => $value) {
            if (is_array($value)) {
                $group = self::withoutId($value, $id);
                if ($group !== []) {
                    $clean[$key] = $group;
                }
            } elseif ((int) $key !== $id) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    // ──────────────────────────────────────────────
    // 4. unitFor()
    // ──────────────────────────────────────────────
    private static function unitFor(Model $record): string
    {
        return match (true) {
            $record instanceof PageType => 'page',
            $record instanceof Industry => 'website',
            default => 'section',
        };
    }
}
