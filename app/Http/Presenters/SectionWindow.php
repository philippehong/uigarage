<?php

/**
 * SectionWindow
 *
 * The preview of a section card in the Sections list: a fixed-size
 * window onto the full page screenshot, starting at the top of the
 * section (Philippe, 2026-12-12). A short navbar then shows with what
 * sits under it, instead of a thin strip squeezed into the frame.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. RATIOS     - window height per width, per device (matches the card frame)
 * 2. present()  - the window start and the page tiles it crosses
 * ---------------------------------------------------------
 *
 * @see resources/js/pages/sections/index.tsx - SectionPreview draws it
 * @see App\Http\Presenters\PageDetailPresenter - the same tiles on the page view
 */

namespace App\Http\Presenters;

use App\Enums\Device;
use App\Models\Section;

class SectionWindow
{
    // ──────────────────────────────────────────────
    // 1. RATIOS
    // ──────────────────────────────────────────────
    // Height divided by width. 16:10 for wide crops, 3:4 for phones,
    // the same frames the cards use.
    private const RATIOS = [
        'desktop' => 10 / 16,
        'tablet' => 10 / 16,
        'mobile' => 4 / 3,
    ];

    // ──────────────────────────────────────────────
    // 2. present()
    // ──────────────────────────────────────────────
    // Sizes are in the page's own units (CSS px), like the section boxes.
    // A section near the bottom moves the window up, so it never runs
    // past the end of the page. Only the tiles the window crosses are
    // sent, usually one or two. Null when the page has no tiles.
    /** @return array{width: int, height: int, tiles: list<array{src: string, top: int, height: int}>}|null */
    public static function present(Section $section, Device $device): ?array
    {
        $images = $section->page->imagesFor($device);
        $box = $section->box($device);

        if ($images === null || $box === null || $images['tiles'] === []) {
            return null;
        }

        $pageWidth = $images['width'];
        $pageHeight = $images['height'];
        $height = (int) min($pageHeight, round($pageWidth * self::RATIOS[$device->value]));
        $start = (int) max(0, min((int) $box['y'], $pageHeight - $height));

        $tiles = [];
        foreach ($images['tiles'] as $tile) {
            $crosses = $tile['top'] < $start + $height && $start < $tile['top'] + $tile['height'];
            if ($crosses) {
                $tiles[] = [
                    'src' => PublicImage::url($tile['path']),
                    'top' => $tile['top'] - $start,
                    'height' => $tile['height'],
                ];
            }
        }

        return ['width' => $pageWidth, 'height' => $height, 'tiles' => $tiles];
    }
}
