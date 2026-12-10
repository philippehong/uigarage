<?php

/**
 * PublicImage
 *
 * Turns stored public image paths into URLs with sizes. Only paths on the
 * public disk (watermarked files) ever go through here, so masters can
 * never reach a visitor this way.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. url()     - public disk path to URL
 * 2. section() - one section image with its size, for no layout shift
 * ---------------------------------------------------------
 *
 * @see App\Http\Presenters\PageCardPresenter
 * @see App\Http\Presenters\PageDetailPresenter
 */

namespace App\Http\Presenters;

use App\Enums\Device;
use App\Models\Section;
use Illuminate\Support\Facades\Storage;

class PublicImage
{
    // ──────────────────────────────────────────────
    // 1. url()
    // ──────────────────────────────────────────────
    public static function url(string $path): string
    {
        return Storage::disk((string) config('uigarage.publishing.public_disk'))->url($path);
    }

    // ──────────────────────────────────────────────
    // 2. section()
    // ──────────────────────────────────────────────
    // Width and height come from the box, scaled to the size's target
    // width, so the browser reserves the right space before the file loads.
    /** @return array{src: string, width: int, height: int}|null */
    public static function section(Section $section, Device $device, string $size): ?array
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
            'src' => self::url($path),
            'width' => $width,
            'height' => (int) round($width * $box['height'] / max(1, $box['width'])),
        ];
    }
}
