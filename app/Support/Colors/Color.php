<?php

/**
 * Color
 *
 * Small colour maths for the style guide (spec 006, research R5): parse
 * the hex values capture stores, find the colour bucket (same rules as
 * station/lib/colors.mjs), and tell near-duplicates apart.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. parse()      - "#rrggbb" or "#rrggbbaa" -> [r, g, b, a] or null
 * 2. hex()        - [r, g, b] -> "#RRGGBB"
 * 3. bucket()     - hue bucket slug (red, blue, gray...), mirrors hueBucket()
 * 4. saturation() / lightness() - HSL parts
 * 5. distance()   - CIE76 delta E between two colours
 * ---------------------------------------------------------
 *
 * @see station/lib/colors.mjs - hueBucket() must stay in step with bucket()
 */

namespace App\Support\Colors;

class Color
{
    // ──────────────────────────────────────────────
    // 1. parse()
    // ──────────────────────────────────────────────
    /** @return array{0: int, 1: int, 2: int, 3: float}|null */
    public static function parse(?string $value): ?array
    {
        if ($value === null || ! preg_match('/^#([0-9a-f]{6})([0-9a-f]{2})?$/i', trim($value), $match)) {
            return null;
        }
        $number = hexdec($match[1]);
        $alpha = isset($match[2]) ? hexdec($match[2]) / 255 : 1.0;

        return [($number >> 16) & 255, ($number >> 8) & 255, $number & 255, round($alpha, 3)];
    }

    // ──────────────────────────────────────────────
    // 2. hex()
    // ──────────────────────────────────────────────
    /** @param array{0: int, 1: int, 2: int} $rgb */
    public static function hex(array $rgb): string
    {
        return sprintf('#%02X%02X%02X', $rgb[0], $rgb[1], $rgb[2]);
    }

    // ──────────────────────────────────────────────
    // 3. bucket()
    // ──────────────────────────────────────────────
    /** @param array{0: int, 1: int, 2: int} $rgb */
    public static function bucket(array $rgb): string
    {
        [$red, $green, $blue] = [$rgb[0] / 255, $rgb[1] / 255, $rgb[2] / 255];
        $max = max($red, $green, $blue);
        $min = min($red, $green, $blue);
        $delta = $max - $min;
        $lightness = self::lightness($rgb);
        $saturation = self::saturation($rgb);

        if ($saturation < 0.15 || $delta < 0.06) {
            return match (true) {
                $lightness > 0.92 => 'white',
                $lightness < 0.12 => 'black',
                default => 'gray',
            };
        }

        $hue = match (true) {
            $max === $red => fmod(($green - $blue) / $delta, 6),
            $max === $green => ($blue - $red) / $delta + 2,
            default => ($red - $green) / $delta + 4,
        };
        $hue = fmod($hue * 60 + 360, 360);

        return match (true) {
            $hue >= 15 && $hue < 45 && $lightness < 0.35 => 'brown',
            $hue < 15 || $hue >= 345 => 'red',
            $hue < 40 => 'orange',
            $hue < 65 => 'yellow',
            $hue < 160 => 'green',
            $hue < 195 => 'teal',
            $hue < 255 => 'blue',
            $hue < 290 => 'purple',
            default => 'pink',
        };
    }

    // ──────────────────────────────────────────────
    // 4. saturation() / lightness()
    // ──────────────────────────────────────────────
    /** @param array{0: int, 1: int, 2: int} $rgb */
    public static function lightness(array $rgb): float
    {
        return (max($rgb[0], $rgb[1], $rgb[2]) + min($rgb[0], $rgb[1], $rgb[2])) / 510;
    }

    /** @param array{0: int, 1: int, 2: int} $rgb */
    public static function saturation(array $rgb): float
    {
        $delta = (max($rgb[0], $rgb[1], $rgb[2]) - min($rgb[0], $rgb[1], $rgb[2])) / 255;
        $lightness = self::lightness($rgb);

        return $delta == 0 ? 0.0 : $delta / (1 - abs(2 * $lightness - 1));
    }

    // ──────────────────────────────────────────────
    // 5. distance()
    // ──────────────────────────────────────────────
    // Below about 3, people do not see two colours as different, so the
    // guide merges them into one swatch.
    /**
     * @param  array{0: int, 1: int, 2: int}  $a
     * @param  array{0: int, 1: int, 2: int}  $b
     */
    public static function distance(array $a, array $b): float
    {
        [$l1, $a1, $b1] = self::lab($a);
        [$l2, $a2, $b2] = self::lab($b);

        return sqrt(($l1 - $l2) ** 2 + ($a1 - $a2) ** 2 + ($b1 - $b2) ** 2);
    }

    /**
     * sRGB -> CIE Lab (D65).
     *
     * @param  array{0: int, 1: int, 2: int}  $rgb
     * @return array{0: float, 1: float, 2: float}
     */
    private static function lab(array $rgb): array
    {
        $linear = array_map(function (int $channel): float {
            $value = $channel / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, [$rgb[0], $rgb[1], $rgb[2]]);

        $x = ($linear[0] * 0.4124 + $linear[1] * 0.3576 + $linear[2] * 0.1805) / 0.95047;
        $y = ($linear[0] * 0.2126 + $linear[1] * 0.7152 + $linear[2] * 0.0722) / 1.0;
        $z = ($linear[0] * 0.0193 + $linear[1] * 0.1192 + $linear[2] * 0.9505) / 1.08883;
        $f = fn (float $t): float => $t > 0.008856 ? $t ** (1 / 3) : 7.787 * $t + 16 / 116;

        return [116 * $f($y) - 16, 500 * ($f($x) - $f($y)), 200 * ($f($y) - $f($z))];
    }
}
