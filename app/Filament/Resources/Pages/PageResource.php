<?php

/**
 * PageResource
 *
 * The review queue: pages the station finished, waiting for an editor to
 * check sections and tags, then approve or reject them.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings       - model, icon, labels, navigation badge
 * 2. form()/table() - delegated to Schemas/ and Tables/
 * 3. canCreate()    - pages only come from the station
 * 4. getPages()     - queue list and the review screen
 * 5. actionLabel()  - Review, Edit or Open, for row buttons
 * ---------------------------------------------------------
 *
 * @see App\Filament\Resources\Pages\Pages\ReviewPage - the review screen
 * @see App\Services\Review\PageReviewService          - what the buttons do
 */

namespace App\Filament\Resources\Pages;

use App\Enums\PageStatus;
use App\Filament\Resources\Pages\Pages\ListPages;
use App\Filament\Resources\Pages\Pages\ReviewPage;
use App\Filament\Resources\Pages\Schemas\PageReviewForm;
use App\Filament\Resources\Pages\Tables\PagesTable;
use App\Models\Page;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class PageResource extends Resource
{
    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    protected static ?string $model = Page::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckBadge;

    protected static ?string $navigationLabel = 'Review';

    protected static ?string $modelLabel = 'page';

    protected static ?int $navigationSort = 0;

    protected static ?string $recordTitleAttribute = 'url';

    // The badge shows how many pages wait for review, so an editor sees the
    // queue size from any admin screen.
    public static function getNavigationBadge(): ?string
    {
        $count = Page::query()->where('status', PageStatus::InReview)->count();

        return $count > 0 ? (string) $count : null;
    }

    // ──────────────────────────────────────────────
    // 2. form() / table()
    // ──────────────────────────────────────────────
    public static function form(Schema $schema): Schema
    {
        return PageReviewForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PagesTable::configure($table);
    }

    // ──────────────────────────────────────────────
    // 3. canCreate()
    // ──────────────────────────────────────────────
    // Pages are registered by the station. Editors add websites instead.
    public static function canCreate(): bool
    {
        return false;
    }

    // ──────────────────────────────────────────────
    // 4. getPages()
    // ──────────────────────────────────────────────
    public static function getPages(): array
    {
        return [
            'index' => ListPages::route('/'),
            'review' => ReviewPage::route('/{record}/review'),
        ];
    }

    // ──────────────────────────────────────────────
    // 5. actionLabel()
    // ──────────────────────────────────────────────
    // One label rule for every table that links to the review screen.
    public static function actionLabel(Page $page): string
    {
        return match (true) {
            $page->status === PageStatus::InReview => 'Review',
            $page->status->tagsAreEditable() => 'Edit',
            default => 'Open',
        };
    }
}
