<?php

/**
 * PageDetailPresenter
 *
 * Turns a publicly visible page into the page view payload (spec 002,
 * US2 and US3): the page tiles per device, every visible section with its
 * box, image, tags and the Copy to AI payload. Only public, watermarked
 * image URLs go out.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. present()   - the whole page
 * 2. devices()   - devices that have tiles, desktop first
 * 3. section()   - one visible section
 * 4. tagGroups() - labeled groups: page type, industry, style
 * 5. hues()      - color families used on the page
 * 6. neighbours() - previous / next page link of the same website
 * ---------------------------------------------------------
 *
 * @see App\Http\Presenters\SectionCopyPayload - the copied JSON
 * @see resources/js/pages/sites/page.tsx      - the page
 */

namespace App\Http\Presenters;

use App\Enums\ColorBucketKind;
use App\Enums\Device;
use App\Models\ColorBucket;
use App\Models\Keyword;
use App\Models\Page;
use App\Models\Section;
use App\Models\Style;
use App\Services\PublicSite\WebsitePageOrder;
use Illuminate\Database\Eloquent\Collection;

class PageDetailPresenter
{
    // ──────────────────────────────────────────────
    // 1. present()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    public static function present(Page $page): array
    {
        $page->loadMissing([
            'website.industry', 'website.styles', 'pageType',
            'sections.sectionType', 'sections.styles', 'sections.keywords', 'sections.colorBuckets',
        ]);
        $website = $page->website;
        $sections = $page->visibleSections();

        // Sections point back to the page we already hold, so building
        // their payloads never queries the page or website again.
        $sections->each(fn (Section $section) => $section->setRelation('page', $page));

        return [
            'id' => $page->id,
            'url' => PageCardPresenter::url($page),
            'title' => $page->title ?: PageCardPresenter::label($page),
            'label' => PageCardPresenter::label($page),
            'description' => $page->description,
            'liveUrl' => $page->url,
            'type' => $page->pageType ? ['name' => $page->pageType->name, 'slug' => $page->pageType->slug] : null,
            'website' => [
                'name' => $website->name,
                'domain' => $website->domain,
                'url' => route('sites.show', ['website' => $website->slug]),
            ],
            'tagGroups' => self::tagGroups($page),
            'hues' => self::hues($sections),
            'devices' => self::devices($page),
            'sections' => $sections->map(fn (Section $section) => self::section($section))->values()->all(),
            ...self::neighbours($page),
        ];
    }

    // ──────────────────────────────────────────────
    // 2. devices()
    // ──────────────────────────────────────────────
    // A device only shows up when its tiles exist, so a page captured on
    // desktop only never shows device tabs.
    /** @return list<array{device: string, label: string, width: int, height: int, tiles: list<array{src: string, top: int, height: int}>}> */
    private static function devices(Page $page): array
    {
        $devices = [];

        foreach (Device::cases() as $device) {
            $images = $page->imagesFor($device);
            if ($images === null || $images['tiles'] === []) {
                continue;
            }

            $devices[] = [
                'device' => $device->value,
                'label' => $device->label(),
                'width' => $images['width'],
                'height' => $images['height'],
                'tiles' => array_map(fn (array $tile) => [
                    'src' => PublicImage::url($tile['path']),
                    'top' => $tile['top'],
                    'height' => $tile['height'],
                ], $images['tiles']),
            ];
        }

        return $devices;
    }

    // ──────────────────────────────────────────────
    // 3. section()
    // ──────────────────────────────────────────────
    // Boxes, images and copy payloads are keyed by device, so switching
    // the device tab needs no new request.
    /** @return array<string, mixed> */
    private static function section(Section $section): array
    {
        $boxes = [];
        $images = [];
        $copy = [];

        foreach ($section->devices() as $device) {
            $boxes[$device->value] = $section->box($device);
            $images[$device->value] = PublicImage::section($section, $device, 'large');
            $copy[$device->value] = SectionCopyPayload::build($section, $device);
        }

        return [
            'slug' => $section->slug,
            'position' => $section->position,
            'title' => $section->title,
            'description' => $section->description,
            'type' => ['name' => $section->sectionType->name, 'slug' => $section->sectionType->slug],
            'styles' => $section->styles->map(fn (Style $style) => $style->name)->values()->all(),
            'keywords' => $section->keywords->map(fn (Keyword $keyword) => $keyword->name)->values()->all(),
            'palette' => array_map(fn (array $color) => ['hex' => (string) $color['hex'], 'share' => (float) $color['share']], $section->palette ?? []),
            'boxes' => $boxes,
            'images' => $images,
            'copy' => $copy,
        ];
    }

    // ──────────────────────────────────────────────
    // 4. tagGroups()
    // ──────────────────────────────────────────────
    // Each group has a label, so a visitor reads "Industry: Developer
    // tools" instead of guessing what a pill means (spec 004, US5). Each
    // tag opens the browse list with that filter. Empty groups are left out.
    /** @return list<array{label: string, tags: list<array{label: string, href: string}>}> */
    private static function tagGroups(Page $page): array
    {
        $website = $page->website;
        $groups = [];

        if ($page->pageType) {
            $groups[] = ['label' => 'Page type', 'tags' => [
                ['label' => $page->pageType->name, 'href' => route('pages.type', ['pageType' => $page->pageType->slug])],
            ]];
        }
        if ($website->industry) {
            $groups[] = ['label' => 'Industry', 'tags' => [
                ['label' => $website->industry->name, 'href' => route('pages.index', ['industry' => $website->industry->slug])],
            ]];
        }
        if ($website->styles->isNotEmpty()) {
            $groups[] = ['label' => 'Style', 'tags' => array_values($website->styles
                ->sortBy('name')
                ->map(fn (Style $style) => ['label' => $style->name, 'href' => route('pages.index', ['style' => $style->slug])])
                ->all())];
        }

        return $groups;
    }

    // ──────────────────────────────────────────────
    // 5. hues()
    // ──────────────────────────────────────────────
    /**
     * @param  Collection<int, Section>  $sections
     * @return list<array{name: string, slug: string, swatch: string|null, href: string}>
     */
    private static function hues(Collection $sections): array
    {
        return array_values($sections
            ->flatMap(fn (Section $section) => $section->colorBuckets)
            ->filter(fn (ColorBucket $bucket) => $bucket->kind === ColorBucketKind::Hue)
            ->unique('id')
            ->sortBy('position')
            ->map(fn (ColorBucket $bucket) => [
                'name' => $bucket->name,
                'slug' => $bucket->slug,
                'swatch' => $bucket->swatch,
                'href' => route('pages.index', ['color' => $bucket->slug]),
            ])->all());
    }

    // ──────────────────────────────────────────────
    // 6. neighbours()
    // ──────────────────────────────────────────────
    // Previous and next pages of the same website, in the website page's
    // order, so a visitor can walk through a whole site (spec 004, US5).
    /** @return array{previous: array{title: string, url: string}|null, next: array{title: string, url: string}|null} */
    private static function neighbours(Page $page): array
    {
        $link = fn (?Page $other) => $other === null ? null : [
            'title' => $other->pageType->name ?? ($other->title ?: $other->path),
            'url' => PageCardPresenter::url($other),
        ];
        $around = WebsitePageOrder::neighbours($page);

        return ['previous' => $link($around['previous']), 'next' => $link($around['next'])];
    }
}
