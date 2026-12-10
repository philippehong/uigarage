<?php

/**
 * SectionDetailPresenter
 *
 * Everything the public section page shows: images per device, tags,
 * colors, the website and page it comes from. Public URLs only.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. present()  - the full section page payload
 * 2. devices()  - large image per device that has one
 * 3. tags()     - type, industry, styles, keywords as hub links
 * 4. colors()   - palette swatches and hue buckets
 * ---------------------------------------------------------
 *
 * @see App\Http\Presenters\SectionCardPresenter   - image and URL helpers
 * @see resources/js/pages/sections/show.tsx       - renders it
 */

namespace App\Http\Presenters;

use App\Enums\ColorBucketKind;
use App\Enums\Device;
use App\Models\ColorBucket;
use App\Models\Keyword;
use App\Models\Section;
use App\Models\Style;

class SectionDetailPresenter
{
    // ──────────────────────────────────────────────
    // 1. present()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    public static function present(Section $section): array
    {
        $section->loadMissing(['page.website.industry', 'page.pageType', 'sectionType', 'styles', 'keywords', 'colorBuckets']);
        $page = $section->page;
        $website = $page->website;

        return [
            'id' => $section->id,
            'url' => SectionCardPresenter::url($section),
            'title' => $section->title ?: SectionCardPresenter::fallbackTitle($section),
            'description' => $section->description,
            'type' => ['name' => $section->sectionType->name, 'slug' => $section->sectionType->slug],
            'website' => ['name' => $website->name, 'domain' => $website->domain],
            'page' => [
                'path' => $page->path,
                'liveUrl' => $page->url,
                'type' => $page->pageType?->name,
            ],
            'devices' => self::devices($section),
            'tags' => self::tags($section),
            'colors' => self::colors($section),
            'watermarked' => true,
        ];
    }

    // ──────────────────────────────────────────────
    // 2. devices()
    // ──────────────────────────────────────────────
    // A device only shows up when its image exists, so a missing tablet
    // capture never gives an empty tab.
    /** @return list<array{device: string, src: string, width: int, height: int}> */
    private static function devices(Section $section): array
    {
        $devices = [];

        foreach (Device::cases() as $device) {
            $image = SectionCardPresenter::image($section, $device, 'large');

            if ($image !== null) {
                $devices[] = ['device' => $device->value, ...$image];
            }
        }

        return $devices;
    }

    // ──────────────────────────────────────────────
    // 3. tags()
    // ──────────────────────────────────────────────
    // Each tag links to the hub of this section type with that filter, so
    // a person can jump to "more pricing sections in fintech". Keywords
    // have no hub filter yet, so they show as plain labels.
    /** @return list<array{label: string, href: string|null}> */
    private static function tags(Section $section): array
    {
        $typeSlug = $section->sectionType->slug;
        $hub = fn (array $query = []) => route('sections.type', ['type' => $typeSlug, ...$query]);
        $industry = $section->page->website->industry;

        return [
            ['label' => $section->sectionType->name, 'href' => $hub()],
            ...($industry ? [['label' => $industry->name, 'href' => $hub(['industry' => $industry->slug])]] : []),
            ...$section->styles->map(fn (Style $style) => ['label' => $style->name, 'href' => $hub(['style' => $style->slug])])->values()->all(),
            ...$section->keywords->map(fn (Keyword $keyword) => ['label' => $keyword->name, 'href' => null])->values()->all(),
        ];
    }

    // ──────────────────────────────────────────────
    // 4. colors()
    // ──────────────────────────────────────────────
    /** @return array{palette: list<array{hex: string, share: float}>, hues: list<array{name: string, slug: string, swatch: string|null, href: string}>} */
    private static function colors(Section $section): array
    {
        $palette = [];
        foreach ($section->palette ?? [] as $color) {
            $palette[] = ['hex' => (string) $color['hex'], 'share' => (float) $color['share']];
        }

        $hues = array_values($section->colorBuckets
            ->filter(fn (ColorBucket $bucket) => $bucket->kind === ColorBucketKind::Hue)
            ->map(fn (ColorBucket $bucket) => [
                'name' => $bucket->name,
                'slug' => $bucket->slug,
                'swatch' => $bucket->swatch,
                'href' => route('sections.type', ['type' => $section->sectionType->slug, 'color' => $bucket->slug]),
            ])->all());

        return ['palette' => $palette, 'hues' => $hues];
    }
}
