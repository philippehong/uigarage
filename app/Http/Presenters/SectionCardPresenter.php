<?php

/**
 * SectionCardPresenter
 *
 * Turns a published section into the small array a gallery card needs.
 * Only public, watermarked image URLs go out. Clean masters never do.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. present()    - one card
 * 2. url()        - the section's public page URL
 * 3. image()      - a public image with its size, for no layout shift
 * 4. publicUrl()  - public disk path to URL
 * 5. fallbackTitle() - "Acme pricing table" when the section has no title
 * ---------------------------------------------------------
 *
 * @see App\Http\Presenters\SectionDetailPresenter - the section page
 * @see resources/js/components/public/section-card.tsx - renders it
 */

namespace App\Http\Presenters;

use App\Enums\Device;
use App\Models\Section;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SectionCardPresenter
{
    // ──────────────────────────────────────────────
    // 1. present()
    // ──────────────────────────────────────────────
    // Expects section.page.website.industry and section.sectionType loaded.
    /** @return array<string, mixed> */
    public static function present(Section $section): array
    {
        $website = $section->page->website;
        $typeName = $section->sectionType->name;

        return [
            'id' => $section->id,
            'url' => self::url($section),
            'title' => $section->title ?: self::fallbackTitle($section),
            'type' => ['name' => $typeName, 'slug' => $section->sectionType->slug],
            'website' => ['name' => $website->name, 'domain' => $website->domain],
            'industry' => $website->industry?->name,
            'image' => self::image($section, Device::Desktop, 'thumb'),
            'alt' => "{$typeName} section, {$website->name}",
        ];
    }

    // ──────────────────────────────────────────────
    // 2. url()
    // ──────────────────────────────────────────────
    public static function url(Section $section): string
    {
        return route('sections.show', [
            'website' => $section->page->website->slug,
            'page' => $section->page->slug,
            'section' => $section->slug,
        ]);
    }

    // ──────────────────────────────────────────────
    // 3. image()
    // ──────────────────────────────────────────────
    // Width and height come from the box, scaled to the size's target
    // width, so the browser reserves the right space before the file loads.
    /** @return array{src: string, width: int, height: int}|null */
    public static function image(Section $section, Device $device, string $size): ?array
    {
        $path = $section->imagePath($device, $size);
        $box = $section->box($device);

        if ($path === null || $box === null) {
            return null;
        }

        $target = (int) config("uigarage.publishing.sizes.{$size}.width");
        $pixelWidth = $box['width'] * $device->density();
        $width = min($target, $pixelWidth);

        return [
            'src' => self::publicUrl($path),
            'width' => $width,
            'height' => (int) round($width * $box['height'] / max(1, $box['width'])),
        ];
    }

    // ──────────────────────────────────────────────
    // 4. publicUrl()
    // ──────────────────────────────────────────────
    public static function publicUrl(string $path): string
    {
        return Storage::disk((string) config('uigarage.publishing.public_disk'))->url($path);
    }

    // ──────────────────────────────────────────────
    // 5. fallbackTitle()
    // ──────────────────────────────────────────────
    // Untitled sections still need a unique, readable title for the page
    // heading and the browser tab, so the website name goes first.
    public static function fallbackTitle(Section $section): string
    {
        return $section->page->website->name.' '.Str::lower($section->sectionType->name);
    }
}
