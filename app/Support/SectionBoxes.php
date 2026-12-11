<?php

/**
 * SectionBoxes
 *
 * The rule for section boxes: every section spans the full width of the
 * page on its device. Only the top and the height come from the page's
 * layout. Before this rule, a section inside a centered container got a
 * narrower box than a full-bleed one, so sections on one page had
 * different widths and the crops looked uneven.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. fullWidth()   - boxes widened to x 0 and the device width
 * 2. isFullWidth() - does every box already follow the rule?
 * 3. widthsFor()   - device => CSS width, from a page's captures
 * ---------------------------------------------------------
 *
 * Used by: StationResultWriter (on save), SectionsFullWidthCommand (old data)
 *
 * @see station/lib/sections.mjs clampBox() - the same rule on the station
 */

namespace App\Support;

use App\Models\Capture;
use App\Models\Page;

class SectionBoxes
{
    // ──────────────────────────────────────────────
    // 1. fullWidth()
    // ──────────────────────────────────────────────
    // $widths maps a device to its CSS width, from the page's captures
    // ("desktop" => 1440). A device with no known width is left alone.
    /**
     * @param  array<string, array{x: int, y: int, width: int, height: int}>  $boxes
     * @param  array<string, int>  $widths
     * @return array<string, array{x: int, y: int, width: int, height: int}>
     */
    public static function fullWidth(array $boxes, array $widths): array
    {
        foreach ($boxes as $device => $box) {
            if (isset($widths[$device]) && $widths[$device] > 0) {
                $boxes[$device] = ['x' => 0, 'y' => (int) $box['y'], 'width' => $widths[$device], 'height' => (int) $box['height']];
            }
        }

        return $boxes;
    }

    // ──────────────────────────────────────────────
    // 2. isFullWidth()
    // ──────────────────────────────────────────────
    /**
     * @param  array<string, array{x: int, y: int, width: int, height: int}>  $boxes
     * @param  array<string, int>  $widths
     */
    public static function isFullWidth(array $boxes, array $widths): bool
    {
        return self::fullWidth($boxes, $widths) == $boxes;
    }

    // ──────────────────────────────────────────────
    // 3. widthsFor()
    // ──────────────────────────────────────────────
    /** @return array<string, int> */
    public static function widthsFor(Page $page): array
    {
        return $page->captures()->get()
            ->mapWithKeys(fn (Capture $capture) => [$capture->device->value => (int) $capture->css_width])
            ->all();
    }
}
