<?php

/**
 * WebsiteForm
 *
 * The website form. On create it only asks for a domain (and an optional
 * name). On edit it shows the tags an editor sets during review.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. configure()     - fields per operation
 * 2. domainIsFree()  - the domain must be new once cleaned
 * ---------------------------------------------------------
 *
 * @see App\Support\DomainNormaliser
 */

namespace App\Filament\Resources\Websites\Schemas;

use App\Models\Industry;
use App\Models\Website;
use App\Services\Review\PageReviewService;
use App\Support\DomainNormaliser;
use Closure;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class WebsiteForm
{
    // ──────────────────────────────────────────────
    // 1. configure()
    // ──────────────────────────────────────────────
    // The domain is fixed after create: slugs and storage paths hang off
    // the website, and a changed domain would be a different website.
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('domain')
                    ->label('Domain')
                    ->placeholder('linear.app')
                    ->helperText('Paste a URL or a domain. We keep the bare domain.')
                    ->required()
                    ->maxLength(255)
                    // Filament evaluates closures given to rules(), so the rule closure
                    // is returned from one instead of passed directly. The record
                    // is passed in because a locked field is still validated on
                    // save, and a website must not be its own duplicate.
                    ->rules([fn (?Website $record): Closure => self::domainIsFree($record)])
                    ->disabledOn('edit'),
                TextInput::make('name')
                    ->label('Name')
                    ->placeholder('Taken from the domain if empty')
                    ->maxLength(255)
                    ->required(fn (string $operation) => $operation === 'edit'),
                // The station fills this from the site's own icons. An editor
                // can replace it when the station found none or a bad one.
                // Cropped to a square and resized to 256 px in the browser.
                FileUpload::make('icon_path')
                    ->label('Site icon')
                    ->helperText('Square, at least 256 x 256 px. Found automatically on capture.')
                    ->image()
                    ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                    ->maxSize(1024)
                    ->imageAspectRatio('1:1')
                    ->automaticallyCropImagesToAspectRatio()
                    ->automaticallyResizeImagesToWidth('256')
                    ->automaticallyResizeImagesToHeight('256')
                    ->disk(fn () => (string) config('uigarage.publishing.public_disk'))
                    ->directory(fn (?Website $record) => "sites/{$record?->id}")
                    ->visibility('public')
                    ->hiddenOn('create'),
                Select::make('industry_id')
                    ->label('Main industry')
                    ->relationship('industry', 'name', fn (Builder $query) => $query->whereNotNull('parent_id'))
                    ->searchable()
                    ->preload()
                    ->hiddenOn('create'),
                Select::make('secondary_industry_id')
                    ->label('Second industry')
                    ->options(fn () => Industry::query()->whereNotNull('parent_id')->orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->hiddenOn('create'),
                Select::make('styles')
                    ->label('Styles')
                    ->relationship('styles', 'name')
                    ->multiple()
                    ->maxItems(PageReviewService::MAX_WEBSITE_STYLES)
                    ->preload()
                    ->hiddenOn('create'),
                Textarea::make('description')
                    ->label('Description')
                    ->rows(4)
                    ->maxLength(2000)
                    ->columnSpanFull()
                    ->hiddenOn('create'),
            ]);
    }

    // ──────────────────────────────────────────────
    // 2. domainIsFree()
    // ──────────────────────────────────────────────
    // Cleans the input first, so "https://www.linear.app" and "linear.app"
    // count as the same website. $ignore is the website being edited.
    public static function domainIsFree(?Website $ignore = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($ignore): void {
            $domain = DomainNormaliser::normalise((string) $value);

            if (! DomainNormaliser::isValid($domain)) {
                $fail('Enter a real domain, such as linear.app.');

                return;
            }

            $taken = Website::query()
                ->where('domain', $domain)
                ->when($ignore, fn (Builder $query) => $query->whereKeyNot($ignore->getKey()))
                ->exists();

            if ($taken) {
                $fail("{$domain} is already in the library.");
            }
        };
    }
}
