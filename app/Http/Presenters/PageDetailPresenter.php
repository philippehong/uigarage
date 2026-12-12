<?php

/**
 * PageDetailPresenter
 *
 * Turns a publicly visible page into the page view payload (spec 002,
 * US2 and US3): the page tiles per device, every visible section with its
 * box, image and the Copy prompt payload, the page's categories and its
 * previous and next page. Only public
 * image URLs go out.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. present()   - the whole page
 * 1b. summary()  - two-sentence TLDR (Summaries), also the meta description
 * 2. devices()   - devices that have tiles, desktop first, clean download for Pro
 * 3. section()   - one visible section, Style card (spec 006 US4), clean downloads for Pro
 * 4. facets()    - titled category groups: page type, industry, style, colors
 * 5. siblings()  - previous and next page of the same website
 * 5b. copyPayload() - Copy prompt payload, structured data only for Pro
 * 6. social()    - the Social preview card: OG image copy, title, text (spec 006 US6)
 * ---------------------------------------------------------
 *
 * @see App\Http\Presenters\SectionCopyPayload - the copied JSON
 * @see resources/js/pages/sites/page.tsx      - the page
 */

namespace App\Http\Presenters;

use App\Enums\ColorBucketKind;
use App\Enums\Device;
use App\Features\StyleGuides;
use App\Models\ColorBucket;
use App\Models\Keyword;
use App\Models\Page;
use App\Models\Section;
use App\Models\Style;
use App\Models\User;
use App\Services\StyleGuides\SectionStyle;
use App\Support\PageTitle;
use App\Support\ReleaseFlags;
use App\Support\Summaries;
use Illuminate\Database\Eloquent\Collection;

class PageDetailPresenter
{
    // ──────────────────────────────────────────────
    // 1. present()
    // ──────────────────────────────────────────────
    // `$viewer` decides the Style card: it shows only with the
    // style-guides flag on for them, and its copy texts only for Pro.
    /** @return array<string, mixed> */
    public static function present(Page $page, ?User $viewer = null): array
    {
        $styleCards = ReleaseFlags::active(StyleGuides::NAME, $viewer);
        $isPro = (bool) $viewer?->isPro();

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
            'title' => PageTitle::display($page),
            'label' => PageCardPresenter::label($page),
            'path' => $page->path ?: '/',
            // The editor's description, else a TLDR built from our data.
            'description' => self::summary($page),
            'liveUrl' => $page->url,
            'type' => $page->pageType ? ['name' => $page->pageType->name, 'slug' => $page->pageType->slug] : null,
            'website' => PageCardPresenter::website($website),
            'facets' => self::facets($page, $sections),
            'siblings' => self::siblings($page),
            'social' => self::social($page),
            'devices' => self::devices($page, $isPro),
            'sections' => $sections->map(fn (Section $section) => self::section($section, $styleCards, $isPro))->values()->all(),
        ];
    }

    // ──────────────────────────────────────────────
    // 1b. summary()
    // ──────────────────────────────────────────────
    // Shared with the meta description in PageController, so the page and
    // Google show the same two sentences.
    public static function summary(Page $page): string
    {
        return Summaries::page($page, array_column(self::devices($page), 'label'));
    }

    // ──────────────────────────────────────────────
    // 2. devices()
    // ──────────────────────────────────────────────
    // A device only shows up when its tiles exist, so a page captured on
    // desktop only never shows device tabs.
    // `download` is the clean HD full page (spec 009, US5). It is only
    // filled for Pro, so the address never reaches a free page.
    /** @return list<array{device: string, label: string, width: int, height: int, tiles: list<array{src: string, top: int, height: int}>, download: string|null}> */
    private static function devices(Page $page, bool $isPro = false): array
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
                'download' => $isPro ? route('downloads.page', ['page' => $page->id, 'device' => $device->value], false) : null,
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
    private static function section(Section $section, bool $styleCards = false, bool $isPro = false): array
    {
        $boxes = [];
        $images = [];
        $copy = [];
        $downloads = [];

        foreach ($section->devices() as $device) {
            $boxes[$device->value] = $section->box($device);
            // Clean HD file (no footer) for Pro only (spec 009, US5).
            $downloads[$device->value] = route('downloads.section', ['section' => $section->id, 'device' => $device->value], false);
            $images[$device->value] = PublicImage::section($section, $device, 'large');
            $copy[$device->value] = self::copyPayload($section, $device, $isPro);
        }

        return [
            'id' => $section->id,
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
            'downloads' => $isPro ? $downloads : null,
            // Null hides the Style button (no measured tokens, or flag off).
            'style' => $styleCards ? SectionStyle::present($section, $isPro) : null,
        ];
    }

    // ──────────────────────────────────────────────
    // 4. facets()
    // ──────────────────────────────────────────────
    // The page's categories, each under its own title ("Page type",
    // "Industry", "Style", "Colors"), so a reader knows what each pill
    // means (spec 004). Every value links to the browse list with that
    // filter. Empty groups are left out. Style comes from the website: it
    // applies to all its pages.
    /**
     * @param  Collection<int, Section>  $sections
     * @return list<array{label: string, items: list<array{label: string, href: string, swatch: string|null}>}>
     */
    private static function facets(Page $page, Collection $sections): array
    {
        $website = $page->website;
        $item = fn (string $label, string $href, ?string $swatch = null) => ['label' => $label, 'href' => $href, 'swatch' => $swatch];

        $groups = [
            ['label' => 'Page type', 'items' => $page->pageType
                ? [$item($page->pageType->name, route('pages.type', ['pageType' => $page->pageType->slug]))]
                : []],
            ['label' => 'Industry', 'items' => $website->industry
                ? [$item($website->industry->name, route('pages.index', ['industry' => $website->industry->slug]))]
                : []],
            ['label' => 'Style', 'items' => array_values($website->styles
                ->map(fn (Style $style) => $item($style->name, route('pages.index', ['style' => $style->slug])))
                ->all())],
            ['label' => 'Colors', 'items' => array_values($sections
                ->flatMap(fn (Section $section) => $section->colorBuckets)
                ->filter(fn (ColorBucket $bucket) => $bucket->kind === ColorBucketKind::Hue)
                ->unique('id')
                ->sortBy('position')
                ->map(fn (ColorBucket $bucket) => $item($bucket->name, route('pages.index', ['color' => $bucket->slug]), $bucket->swatch))
                ->all())],
        ];

        return array_values(array_filter($groups, fn (array $group) => $group['items'] !== []));
    }

    // ──────────────────────────────────────────────
    // 5. siblings()
    // ──────────────────────────────────────────────
    // The previous and next public page of the same website, in capture
    // order (home first), each named by its title, so a reader can walk through a whole site
    // without going back to the list. Two small queries on indexed columns.
    /** @return array{previous: array{label: string, url: string}|null, next: array{label: string, url: string}|null} */
    private static function siblings(Page $page): array
    {
        $link = function (?Page $sibling) use ($page): ?array {
            if ($sibling === null) {
                return null;
            }
            $sibling->setRelation('website', $page->website);

            return [
                // The page name ("GitHub Features") names it best; two pages
                // can share a page type. The UI truncates long names.
                'label' => PageTitle::display($sibling),
                'url' => PageCardPresenter::url($sibling),
            ];
        };

        $visible = fn () => Page::query()->publiclyVisible()->where('pages.website_id', $page->website_id)->with('pageType');

        return [
            'previous' => $link($visible()->where('pages.id', '<', $page->id)->orderByDesc('pages.id')->first()),
            'next' => $link($visible()->where('pages.id', '>', $page->id)->orderBy('pages.id')->first()),
        ];
    }

    // ──────────────────────────────────────────────
    // 5b. copyPayload()
    // ──────────────────────────────────────────────
    // Copy prompt is Pro only (Philippe, 2026-12-12). Free viewers still get
    // the payload, because Download names its file from `source`, but
    // without the measured layout, tokens and copy (structured_data),
    // which is what Pro pays for. Their button shows the paywall.
    /** @return array<string, mixed> */
    private static function copyPayload(Section $section, Device $device, bool $isPro): array
    {
        $payload = SectionCopyPayload::build($section, $device);

        if (! $isPro) {
            $payload['section']['structured_data'] = null;
        }

        return $payload;
    }

    // ──────────────────────────────────────────────
    // 6. social()
    // ──────────────────────────────────────────────
    // Free for everyone (spec 006 US6). Only our stored copy of the image
    // goes out, never the site's own address. null when the page has no
    // OG image and no OG or meta text, so the card is not shown.
    /** @return array{image: array{src: string, width: int, height: int}|null, title: string|null, description: string|null, domain: string}|null */
    private static function social(Page $page): ?array
    {
        $image = $page->og_image !== null
            ? ['src' => PublicImage::url($page->og_image['path']), 'width' => (int) $page->og_image['width'], 'height' => (int) $page->og_image['height']]
            : null;
        $title = $page->og_title ?? $page->original_title;
        $description = $page->og_description ?? $page->meta_description;

        if ($image === null && $page->og_title === null && $description === null) {
            return null;
        }

        return [
            'image' => $image,
            'title' => $title,
            'description' => $description,
            'domain' => $page->website->domain,
        ];
    }
}
