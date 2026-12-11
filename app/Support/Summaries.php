<?php

/**
 * Summaries
 *
 * The two-sentence TLDR shown under the heading of a website page and a
 * page view, and used as their meta description (SEO). An editor can
 * write their own in review (page description, website description).
 * When they have not, one is built from facts we already store, so it is
 * never wrong:
 *
 *   "Stripe is a payments website at stripe.com. UI Garage has 7 of its
 *    pages, including the home, pricing and about pages, with 52
 *    sections outlined and tagged."
 *
 *   "GitHub Features is the product and features page of GitHub, at
 *    github.com/features. It has 10 sections, including a hero, a logo
 *    cloud, a features grid and a footer, captured on desktop, tablet
 *    and mobile."
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. website() - the website TLDR
 * 2. page()    - the page TLDR
 * 3. Helpers   - "a hero, a features grid and a footer", "1 page"
 * ---------------------------------------------------------
 *
 * Used by: WebsiteController, PageController, PageDetailPresenter
 */

namespace App\Support;

use App\Models\Page;
use App\Models\Section;
use App\Models\Website;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class Summaries
{
    // ──────────────────────────────────────────────
    // 1. website()
    // ──────────────────────────────────────────────
    // $pages are the website's public pages, already loaded by the
    // controller, so this adds no queries beyond the section count.
    /** @param  Collection<int, Page>  $pages */
    public static function website(Website $website, Collection $pages): string
    {
        if (filled($website->description)) {
            return trim((string) $website->description);
        }

        $industry = $website->industry?->name;
        $first = $industry !== null
            ? "{$website->name} is ".self::article($industry).' '.self::lower($industry)." website at {$website->domain}."
            : "{$website->name} is a website at {$website->domain}.";

        $types = $pages->map(fn (Page $page) => $page->pageType?->name)->filter()->unique()
            ->map(fn (string $type) => self::lower($type))->take(3)->values()->all();
        // One count query: public sections of these pages only.
        $sections = Section::query()->whereIn('page_id', $pages->pluck('id')->all())
            ->whereNotNull('published_at')->where('is_hidden', false)->count();

        $second = "UI Garage has {$pages->count()} of its pages"
            .($types !== [] ? ', including the '.self::join($types).' '.(count($types) === 1 ? 'page' : 'pages') : '')
            .($sections > 0 ? ', with '.self::count($sections, 'section', 'sections').' outlined and tagged.' : '.');

        return "{$first} {$second}";
    }

    // ──────────────────────────────────────────────
    // 2. page()
    // ──────────────────────────────────────────────
    // $devices are the device labels that have images ("Desktop").
    /** @param  list<string>  $devices */
    public static function page(Page $page, array $devices = []): string
    {
        if (filled($page->description)) {
            return trim((string) $page->description);
        }

        $website = $page->website;
        $name = PageTitle::display($page);
        $type = $page->pageType?->name;
        $address = $website->domain.($page->path && $page->path !== '/' ? $page->path : '');
        $first = $type !== null
            ? "{$name} is the ".self::lower($type)." page of {$website->name}, at {$address}."
            : "{$name} is a page of {$website->name}, at {$address}.";

        $sections = $page->visibleSections();
        $types = $sections->map(fn ($section) => $section->sectionType->name)->filter()->unique()
            ->map(fn (string $type) => self::article($type).' '.self::lower($type))->take(4)->values()->all();
        $deviceList = self::join(array_map(fn (string $device) => Str::lower($device), $devices));
        $on = $deviceList !== '' ? ", captured on {$deviceList}" : '';

        $second = $sections->isEmpty()
            ? 'It was captured from the live site'.($deviceList !== '' ? " on {$deviceList}" : '').'.'
            : 'It has '.self::count($sections->count(), 'section', 'sections')
                .($types !== [] ? ', including '.self::join($types) : '').$on.'.';

        return "{$first} {$second}";
    }

    // ──────────────────────────────────────────────
    // 3. Helpers
    // ──────────────────────────────────────────────
    /** @param  array<int, string>  $items */
    private static function join(array $items): string
    {
        $items = array_values($items);
        if (count($items) <= 1) {
            return $items[0] ?? '';
        }
        $last = array_pop($items);

        return implode(', ', $items)." and {$last}";
    }

    private static function count(int $count, string $one, string $many): string
    {
        return $count.' '.($count === 1 ? $one : $many);
    }

    // "FAQ" stays upper case, "Logo cloud" becomes "logo cloud".
    private static function lower(string $words): string
    {
        return implode(' ', array_map(fn (string $word) => preg_match('/^[A-Z0-9]{2,}$/', $word) === 1 ? $word : Str::lower($word), explode(' ', $words)));
    }

    // "an FAQ", "an e-commerce", "a hero"
    private static function article(string $word): string
    {
        return preg_match('/^(faq|[aeio])/i', $word) === 1 ? 'an' : 'a';
    }
}
