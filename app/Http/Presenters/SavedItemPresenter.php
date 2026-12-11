<?php

/**
 * SavedItemPresenter
 *
 * Shapes saved pages and sections for the Saved pages (spec 009, US3):
 * a title, where it comes from, a link and one thumbnail. Items whose
 * page or section is no longer public are left out by the callers.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. present()     - one saved item
 * 2. cover()       - the thumbnail a collection card shows
 * 3. sectionThumb() - a section's small image, desktop first
 * ---------------------------------------------------------
 *
 * @see resources/js/pages/saved/show.tsx
 */

namespace App\Http\Presenters;

use App\Enums\Device;
use App\Models\CollectionItem;
use App\Models\Section;
use App\Support\PageTitle;

class SavedItemPresenter
{
    // ──────────────────────────────────────────────
    // 1. present()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    public static function present(CollectionItem $item): array
    {
        $page = $item->page;
        $section = $item->section;
        $pageUrl = PageCardPresenter::url($page);

        if ($section !== null) {
            return [
                'key' => $item->item_key,
                'kind' => 'section',
                'id' => $section->id,
                'title' => $section->title ?? $section->sectionType->name,
                'type' => $section->sectionType->name,
                'page_title' => PageTitle::display($page),
                'website' => PageCardPresenter::website($page->website),
                'url' => "{$pageUrl}#{$section->slug}",
                'image' => self::sectionThumb($section),
            ];
        }

        return [
            'key' => $item->item_key,
            'kind' => 'page',
            'id' => $page->id,
            'title' => PageTitle::display($page),
            'type' => $page->pageType?->name,
            'page_title' => null,
            'website' => PageCardPresenter::website($page->website),
            'url' => $pageUrl,
            'image' => PageCardPresenter::card($page),
        ];
    }

    // ──────────────────────────────────────────────
    // 2. cover()
    // ──────────────────────────────────────────────
    /** @return array{src: string, width: int, height: int}|null */
    public static function cover(?CollectionItem $item): ?array
    {
        if ($item === null) {
            return null;
        }

        return $item->section !== null ? self::sectionThumb($item->section) : PageCardPresenter::card($item->page);
    }

    // ──────────────────────────────────────────────
    // 3. sectionThumb()
    // ──────────────────────────────────────────────
    /** @return array{src: string, width: int, height: int}|null */
    private static function sectionThumb(Section $section): ?array
    {
        foreach ([Device::Desktop, Device::Tablet, Device::Mobile] as $device) {
            $image = PublicImage::section($section, $device, 'thumb');

            if ($image !== null) {
                return $image;
            }
        }

        return null;
    }
}
