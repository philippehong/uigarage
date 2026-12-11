<?php

/**
 * PageCardPresenter
 *
 * Turns a publicly visible page into the small array a page card needs:
 * the 4:3 card image, the website and the page type (spec 002, US1).
 * Only public image URLs go out.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. present()  - one card
 * 2. url()      - the page's public URL
 * 3. card()     - the card image with its size, for no layout shift
 * 4. label()    - "Acme pricing page" for titles and alt text
 * ---------------------------------------------------------
 *
 * @see resources/js/components/public/page-card.tsx - renders it
 */

namespace App\Http\Presenters;

use App\Models\Page;
use Illuminate\Support\Str;

class PageCardPresenter
{
    // ──────────────────────────────────────────────
    // 1. present()
    // ──────────────────────────────────────────────
    // Expects page.website.industry and page.pageType loaded.
    /** @return array<string, mixed> */
    public static function present(Page $page): array
    {
        $website = $page->website;

        return [
            'id' => $page->id,
            'url' => self::url($page),
            'title' => $page->title ?: self::label($page),
            'type' => $page->pageType ? ['name' => $page->pageType->name, 'slug' => $page->pageType->slug] : null,
            'website' => [
                'name' => $website->name,
                'domain' => $website->domain,
                'url' => route('sites.show', ['website' => $website->slug]),
                'icon' => WebsiteCardPresenter::icon($website),
            ],
            'industry' => $website->industry?->name,
            'image' => self::card($page),
            'alt' => self::label($page),
        ];
    }

    // ──────────────────────────────────────────────
    // 2. url()
    // ──────────────────────────────────────────────
    public static function url(Page $page): string
    {
        return route('sites.page', ['website' => $page->website->slug, 'page' => $page->slug]);
    }

    // ──────────────────────────────────────────────
    // 3. card()
    // ──────────────────────────────────────────────
    // The card is always 4:3 at card_width, so the size is known without
    // reading the file. Null until the images are built.
    /** @return array{src: string, width: int, height: int}|null */
    public static function card(Page $page): ?array
    {
        foreach ($page->images ?? [] as $device) {
            if (isset($device['card'])) {
                $width = (int) config('uigarage.publishing.card_width');

                return ['src' => PublicImage::url($device['card']), 'width' => $width, 'height' => (int) round($width * 0.75)];
            }
        }

        return null;
    }

    // ──────────────────────────────────────────────
    // 4. label()
    // ──────────────────────────────────────────────
    // The home page reads "Acme home page", others "Acme pricing page".
    // A page with no type yet is just "Acme page".
    public static function label(Page $page): string
    {
        $type = $page->pageType ? Str::lower($page->pageType->name).' ' : '';

        return "{$page->website->name} {$type}page";
    }
}
