<?php

/**
 * PagesRelationManager
 *
 * Lists a website's pages on its edit screen, with status and failure
 * reason, and a link to review each page in review.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. table() - columns and the Review link
 * ---------------------------------------------------------
 *
 * @see App\Filament\Resources\Pages\PageResource - the review screen
 */

namespace App\Filament\Resources\Websites\RelationManagers;

use App\Enums\FailureReason;
use App\Enums\PageStatus;
use App\Filament\Actions\DeletePageAction;
use App\Filament\Resources\Pages\PageResource;
use App\Models\Page;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PagesRelationManager extends RelationManager
{
    protected static string $relationship = 'pages';

    // ──────────────────────────────────────────────
    // 1. table()
    // ──────────────────────────────────────────────
    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('path')
            ->columns([
                TextColumn::make('path'),
                TextColumn::make('pageType.name')->label('Type'),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (PageStatus $state) => $state->label())
                    ->color(fn (PageStatus $state) => $state->color()),
                TextColumn::make('failure_reason')
                    ->label('Failure')
                    ->formatStateUsing(fn (?FailureReason $state) => $state?->label())
                    ->tooltip(fn (Page $record) => $record->failure_message),
                TextColumn::make('sections_count')->counts('sections')->label('Sections'),
            ])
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
