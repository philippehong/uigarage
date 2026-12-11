<?php

/**
 * PagesTable
 *
 * The review queue table. It opens on pages in review, oldest first, so
 * nothing waits forever, and shows how many fields the AI was unsure of.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. configure() - columns, status filter (default in review), Review action
 * ---------------------------------------------------------
 *
 * @see App\Filament\Resources\Pages\Pages\ReviewPage
 */

namespace App\Filament\Resources\Pages\Tables;

use App\Enums\PageStatus;
use App\Filament\Actions\DeletePageAction;
use App\Filament\Resources\Pages\PageResource;
use App\Models\Page;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PagesTable
{
    // ──────────────────────────────────────────────
    // 1. configure()
    // ──────────────────────────────────────────────
    // No bulk actions: every page is approved one by one (spec FR-020).
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('submitted_at', 'asc')
            // Refreshes every 10 s while a page is publishing, so its badge
            // turns "Published" on its own. No polling otherwise.
            ->poll(fn () => Page::query()->where('status', PageStatus::Approved)->whereNull('failure_message')->exists() ? '10s' : null)
            ->columns([
                TextColumn::make('website.name')->label('Website')->searchable(),
                TextColumn::make('path')->searchable(),
                TextColumn::make('pageType.name')->label('Type'),
                // "Publishing..." between approve and live, "Publish failed"
                // with the reason on hover (Page::statusLabel()).
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (Page $record) => $record->statusLabel())
                    ->color(fn (Page $record) => $record->statusColor())
                    ->tooltip(fn (Page $record) => $record->status === PageStatus::Approved ? ($record->failure_message ?? 'Making the public images. Usually 2 to 5 minutes.') : null),
                TextColumn::make('sections_count')->counts('sections')->label('Sections'),
                TextColumn::make('low_confidence_count')
                    ->label('Unsure')
                    ->tooltip('Fields the AI was not sure about')
                    ->badge()
                    ->color(fn (int $state) => $state > 0 ? 'warning' : 'gray')
                    ->sortable(),
                TextColumn::make('submitted_at')->label('Captured')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(PageStatus::cases())->mapWithKeys(fn (PageStatus $status) => [$status->value => $status->label()])->all())
                    ->default(PageStatus::InReview->value),
            ])
            ->recordUrl(fn (Page $record) => PageResource::getUrl('review', ['record' => $record]))
            ->recordActions([
                Action::make('review')
                    // Review while in review, Edit once reviewed (tags stay
                    // editable on live pages), Open when there is nothing to edit.
                    ->label(fn (Page $record) => PageResource::actionLabel($record))
                    ->url(fn (Page $record) => PageResource::getUrl('review', ['record' => $record])),
                DeletePageAction::make(),
            ]);
    }
}
