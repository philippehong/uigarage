<?php

/**
 * StyleGuidePreview
 *
 * The small style guide card in the page view's action box: a few real
 * swatches and font names that pull people into the full guide, plus
 * the DESIGN.md link for Pro members (2026-12-12, Philippe).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. for()     - the preview, or null when the guide link is hidden
 * 2. colors()  - up to 5 swatches, one per role first, then the rest
 * 3. fonts()   - up to 2 font names, heading font first
 * ---------------------------------------------------------
 *
 * @see App\Support\StyleGuideLink                       - same visibility rule
 * @see App\Http\Controllers\PublicSite\PageController   - passes it to the page
 * @see resources/js/components/public/page-actions.tsx  - draws it
 */

namespace App\Support;

use App\Models\User;
use App\Models\Website;

class StyleGuidePreview
{
    // The roles a designer looks at first. Brand leads so the most
    // recognisable colour sits on the left of the strip.
    private const ROLE_ORDER = ['brand', 'surface', 'text', 'accent', 'border'];

    private const MAX_COLORS = 5;

    private const MAX_FONTS = 2;

    // ──────────────────────────────────────────────
    // 1. for()
    // ──────────────────────────────────────────────
    // Null whenever the "Style guide" link would be hidden (flag off or
    // no guide built), so the box never links to a 404.
    /**
     * @return array{href: string, colors: list<string>, color_count: int, fonts: list<string>, font_count: int, design_md: string|null}|null
     */
    public static function for(Website $website, ?User $user): ?array
    {
        $href = StyleGuideLink::for($website, $user);
        $guide = $website->styleGuide;

        if ($href === null || $guide === null) {
            return null;
        }

        $data = (array) $guide->data;
        $colors = self::colors((array) ($data['colors'] ?? []));
        $fonts = array_values(array_filter(array_map(
            fn (mixed $font) => is_array($font) ? (string) ($font['name'] ?? '') : '',
            (array) ($data['fonts'] ?? []),
        )));

        return [
            'href' => $href,
            'colors' => $colors['shown'],
            'color_count' => $colors['count'],
            'fonts' => array_slice($fonts, 0, self::MAX_FONTS),
            'font_count' => count($fonts),
            // Pro only: the same download the style guide page offers.
            // The box fetches it as text and copies it.
            'design_md' => $user?->isPro()
                ? route('sites.style-guide.download', ['website' => $website->slug, 'format' => 'design-md'])
                : null,
        ];
    }

    // ──────────────────────────────────────────────
    // 2. colors()
    // ──────────────────────────────────────────────
    // One colour per role first, so the strip shows the range of the
    // palette rather than five greys from the text role.
    /**
     * @param  array<string, mixed>  $roles
     * @return array{shown: list<string>, count: int}
     */
    private static function colors(array $roles): array
    {
        $all = [];
        foreach (self::ROLE_ORDER as $role) {
            foreach ((array) ($roles[$role] ?? []) as $color) {
                if (is_array($color) && is_string($color['hex'] ?? null)) {
                    $all[$role][] = strtoupper($color['hex']);
                }
            }
        }

        $unique = array_values(array_unique(array_merge(...array_values($all ?: [[]]))));

        $shown = [];
        foreach ($all as $hexes) {
            $first = $hexes[0];
            if (! in_array($first, $shown, true)) {
                $shown[] = $first;
            }
        }
        foreach ($unique as $hex) {
            if (! in_array($hex, $shown, true)) {
                $shown[] = $hex;
            }
        }

        return ['shown' => array_slice($shown, 0, self::MAX_COLORS), 'count' => count($unique)];
    }
}
