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

use App\Filament\Support\TaxonomyOptions;
use App\Models\Website;
use App\Support\DomainNormaliser;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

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
                    // is returned from one instead of passed directly. The check only
                    // runs on create: on edit the domain is locked and would always
                    // match the website being saved.
                    ->rules(fn (string $operation): array => $operation === 'create' ? [self::domainIsFree()] : [])
                    ->disabledOn('edit'),
                TextInput::make('name')
                    ->label('Name')
                    ->placeholder('Taken from the domain if empty')
                    ->maxLength(255)
                    ->required(fn (string $operation) => $operation === 'edit'),
                Select::make('industry_id')
                    ->label('Main industry')
                    // Grouped like the review screen, and typing a group
                    // name ("SaaS") lists that whole group.
                    ->options(fn () => TaxonomyOptions::industries())
                    ->searchable()
                    ->getSearchResultsUsing(fn (?string $search) => TaxonomyOptions::searchIndustries($search))
                    ->hiddenOn('create'),
                Select::make('secondary_industry_id')
                    ->label('Second industry')
                    ->options(fn () => TaxonomyOptions::industries())
                    ->searchable()
                    ->getSearchResultsUsing(fn (?string $search) => TaxonomyOptions::searchIndustries($search))
                    ->hiddenOn('create'),
                Select::make('styles')
                    ->label('Styles')
                    ->relationship('styles', 'name')
                    ->multiple()
                    ->maxItems(3)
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
    // count as the same website.
    public static function domainIsFree(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $domain = DomainNormaliser::normalise((string) $value);

            if (! DomainNormaliser::isValid($domain)) {
                $fail('Enter a real domain, such as linear.app.');

                return;
            }

            if (Website::query()->where('domain', $domain)->exists()) {
                $fail("{$domain} is already in the library.");
            }
        };
    }
}
