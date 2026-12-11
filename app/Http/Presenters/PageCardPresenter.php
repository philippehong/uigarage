<?php

/**
 * PageCardPresenter
 *
 * Turns a publicly visible page into the small array a page card needs:
 * the 4:3 card image, the website, the path and the page type (spec 002).
 * Only public image URLs go out.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. present()  - one card
 * 2. url()      - the page's public URL
 * 3. card()     - the card image with its size, for no layout shift
 * 4. label()    - "Acme pricing page" for titles and alt text (PageTitles)
 * 5. website()  - the website block every card and page header shows
 * 6. icon()     - the website's 256x256 icon URL, or null for a letter
 * ---------------------------------------------------------
 *
 * @see resources/js/components/public/page-card.tsx - renders it
 */

namespace App\Http\Presenters;

use App\Models\Page;
use App\Models\Website;
use App\Support\PageTitles;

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
            // The path on the live site ("/pricing"), shown on the website
            // page where every card has the same site name.
            'path' => $page->path ?: '/',
            // A generated title (PageTitles), never the site's own <title>.
            'title' => self::label($page),
            'type' => $page->pageType ? ['name' => $page->pageType->name, 'slug' => $page->pageType->slug] : null,
            'website' => self::website($website),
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
    // Two pages of the same type get their path part: "Acme blog page:
    // Launch". A page with no type yet is just "Acme page".
    public static function label(Page $page): string
    {
        return app(PageTitles::class)->heading($page);
    }

    // ──────────────────────────────────────────────
    // 5. website()
    // ──────────────────────────────────────────────
    // One shape for the website on cards and the page view, so the icon
    // shows the same way everywhere.
    /** @return array{name: string, domain: string, url: string, icon: string|null} */
    public static function website(Website $website): array
    {
        return [
            'name' => $website->name,
            'domain' => $website->domain,
            'url' => route('sites.show', ['website' => $website->slug]),
            'icon' => self::icon($website),
        ];
    }

    // ──────────────────────────────────────────────
    // 6. icon()
    // ──────────────────────────────────────────────
    // Null until websites:fetch-icons or the station finish found one. The
    // React side then shows the website's first letter instead.
    public static function icon(Website $website): ?string
    {
        return $website->icon_path ? PublicImage::url($website->icon_path) : null;
    }
}
