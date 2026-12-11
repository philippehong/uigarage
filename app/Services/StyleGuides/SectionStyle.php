<?php

/**
 * SectionStyle
 *
 * The "Style" card of one section on the page view (spec 006, US4): its
 * fonts, sizes, weights, colours, gaps, radius and shadows, read from the
 * tokens the station measured (structured_data.tokens). Pro members also
 * get the same values as CSS variables and a Tailwind 4 theme to copy.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. LIMITS    - how many values of each kind the card shows
 * 2. present() - the card payload, or null when nothing was measured
 * 3. Readers   - values of one kind, cleaned and checked
 * ---------------------------------------------------------
 *
 * @see App\Http\Presenters\PageDetailPresenter - adds it to each section
 * @see App\Services\StyleGuides\StyleGuideExporter::forSection()
 * @see station/lib/layout.mjs tallyTokens() - what the tokens look like
 * @see resources/js/components/public/section-style-card.tsx
 */

namespace App\Services\StyleGuides;

use App\Models\Section;

class SectionStyle
{
    // ──────────────────────────────────────────────
    // 1. LIMITS
    // ──────────────────────────────────────────────
    // The tokens are sorted by how often they are used, so the first few
    // are the section's look. The long tail is noise (one odd caption).
    private const LIMITS = ['fonts' => 3, 'sizes' => 6, 'weights' => 4, 'colors' => 6, 'surfaces' => 4, 'gaps' => 4, 'radii' => 4, 'shadows' => 3];

    // ──────────────────────────────────────────────
    // 2. present()
    // ──────────────────────────────────────────────
    // Only values go out, never image paths or the layout tree. The copy
    // texts are built for Pro only: others see the values and "Get Pro".
    /** @return array<string, mixed>|null */
    public static function present(Section $section, bool $isPro): ?array
    {
        $tokens = $section->structured_data['tokens'] ?? null;

        if (! is_array($tokens)) {
            return null;
        }

        $style = [
            'fonts' => self::strings($tokens['fonts'] ?? [], 'fonts', fn (string $font) => trim(str_replace(['"', "'", ';', '{', '}'], '', $font))),
            'sizes' => self::numbers($tokens['sizes'] ?? [], 'sizes', min: 6, max: 400),
            'weights' => self::numbers($tokens['weights'] ?? [], 'weights', min: 100, max: 1000),
            'colors' => self::colors($tokens['textColors'] ?? [], 'colors'),
            'surfaces' => self::colors($tokens['surfaces'] ?? [], 'surfaces'),
            'gaps' => self::numbers($tokens['gaps'] ?? [], 'gaps', min: 1, max: 400),
            'radii' => self::numbers($tokens['radii'] ?? [], 'radii', min: 1, max: 9999),
            'shadows' => self::strings($tokens['shadows'] ?? [], 'shadows', fn (string $shadow) => preg_match('/^[\w\s.,#()%\-]+$/', $shadow) ? $shadow : ''),
        ];

        if (array_filter($style) === []) {
            return null;
        }

        // Sizes read best largest first, like a type scale.
        rsort($style['sizes']);

        $exporter = new StyleGuideExporter;
        $style['exports'] = $isPro ? [
            'css' => $exporter->sectionCss($style),
            'tailwind' => $exporter->sectionTailwind($style),
        ] : null;

        return $style;
    }

    // ──────────────────────────────────────────────
    // 3. Readers
    // ──────────────────────────────────────────────
    // Each token is {value, uses}. Anything else is skipped, so an old or
    // odd capture shows fewer values instead of breaking the page.
    /** @return list<mixed> */
    private static function values(mixed $tokens): array
    {
        if (! is_array($tokens)) {
            return [];
        }

        return array_values(array_map(
            fn (mixed $token) => is_array($token) ? ($token['value'] ?? null) : null,
            $tokens,
        ));
    }

    /**
     * @param  callable(string): string  $clean
     * @return list<string>
     */
    private static function strings(mixed $tokens, string $kind, callable $clean): array
    {
        $found = [];
        foreach (self::values($tokens) as $value) {
            $text = is_string($value) ? mb_substr($clean($value), 0, 120) : '';
            if ($text !== '' && ! in_array($text, $found, true)) {
                $found[] = $text;
            }
        }

        return array_slice($found, 0, self::LIMITS[$kind]);
    }

    /** @return list<int> */
    private static function numbers(mixed $tokens, string $kind, int $min, int $max): array
    {
        $found = [];
        foreach (self::values($tokens) as $value) {
            if (is_numeric($value) && (int) $value >= $min && (int) $value <= $max && ! in_array((int) $value, $found, true)) {
                $found[] = (int) $value;
            }
        }

        return array_slice($found, 0, self::LIMITS[$kind]);
    }

    // #rrggbb or #rrggbbaa (see-through), lower case.
    /** @return list<string> */
    private static function colors(mixed $tokens, string $kind): array
    {
        return self::strings($tokens, $kind, fn (string $color) => preg_match('/^#([0-9a-f]{6}|[0-9a-f]{8})$/i', $color) ? strtolower($color) : '');
    }
}
