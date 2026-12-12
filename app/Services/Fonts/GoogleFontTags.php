<?php

/**
 * GoogleFontTags
 *
 * Google Fonts' own classification of its ~1,900 families (spec 012,
 * US2). Google publishes tags such as "/Sans/Neo Grotesque, 100" for Inter
 * or "/Serif/Didone, 100" for Playfair Display in its open google/fonts
 * repository. We turn that file into one category and subcategory per
 * family and keep the result in the repo, so a capture never waits on
 * the network.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. SOURCE_URL / FILE  - where the tags come from, where we keep them
 * 2. lookup()           - "Inter" => ['sans-serif', 'Neo grotesque']
 * 3. parseCsv()         - Google's CSV => family => [category, subcategory]
 * 4. pickForFamily()    - the rules that turn one family's tags into an answer
 * 5. SUBCATEGORY_NAMES  - Google's tag names in plain words
 * ---------------------------------------------------------
 *
 * @see App\Console\Commands\RefreshGoogleFontTagsCommand - rebuilds FILE
 * @see App\Services\Fonts\FontCategorizer               - the caller
 */

namespace App\Services\Fonts;

class GoogleFontTags
{
    // ──────────────────────────────────────────────
    // 1. SOURCE_URL / FILE
    // ──────────────────────────────────────────────
    public const SOURCE_URL = 'https://raw.githubusercontent.com/google/fonts/main/tags/all/families.csv';

    public const FILE = 'data/google-font-categories.json';

    /** @var array<string, array{0: string, 1: string|null}>|null keyed by lowercase family name */
    private ?array $table = null;

    // ──────────────────────────────────────────────
    // 2. lookup()
    // ──────────────────────────────────────────────
    /** @return array{0: string, 1: string|null}|null */
    public function lookup(string $family): ?array
    {
        if ($this->table === null) {
            $path = resource_path(self::FILE);
            $decoded = is_file($path) ? json_decode((string) file_get_contents($path), true) : [];
            $this->table = [];
            foreach ((array) $decoded as $name => $answer) {
                $this->table[strtolower((string) $name)] = [(string) $answer[0], $answer[1] ?? null];
            }
        }

        return $this->table[strtolower(trim($family))] ?? null;
    }

    // ──────────────────────────────────────────────
    // 3. parseCsv()
    // ──────────────────────────────────────────────
    // Rows look like: Inter,,/Sans/Neo Grotesque,100
    // (family, axis or empty, tag, weight 0-100). Quality, Expressive,
    // Seasonal and Purpose tags say nothing about the letter shapes, so
    // only Sans, Serif, Slab, Script, Monospace and Theme rows count.
    /** @return array<string, array{0: string, 1: string|null}> */
    public static function parseCsv(string $csv): array
    {
        $tags = [];
        foreach (preg_split('/\R/', $csv) ?: [] as $line) {
            $row = str_getcsv($line, escape: '\\');
            if (count($row) < 4 || $row[1] !== '') {
                continue;
            }
            [$family, , $tag, $weight] = $row;
            if (preg_match('#^/(Sans|Serif|Slab|Script|Monospace|Theme)/(.+)$#', $tag, $match) !== 1) {
                continue;
            }
            $tags[$family][] = [$match[1], $match[2], (float) $weight];
        }

        $answers = [];
        foreach ($tags as $family => $familyTags) {
            $answer = self::pickForFamily($familyTags);
            if ($answer !== null) {
                $answers[$family] = $answer;
            }
        }
        ksort($answers, SORT_NATURAL | SORT_FLAG_CASE);

        return $answers;
    }

    // ──────────────────────────────────────────────
    // 4. pickForFamily()
    // ──────────────────────────────────────────────
    // 1. Monospace weighted 50+ wins: JetBrains Mono is also tagged
    //    Sans/Geometric, but designers look for it under Monospace.
    // 2. Otherwise the shape tag (Sans, Serif, Slab, Script) with the
    //    highest weight.
    // 3. A decorative theme (Pixel, Stencil, Blackletter...) weighted
    //    higher than every shape tag makes the font Display. Brush with no
    //    shape tag counts as Script.
    /**
     * @param  list<array{0: string, 1: string, 2: float}>  $familyTags  [group, name, weight]
     * @return array{0: string, 1: string|null}|null
     */
    private static function pickForFamily(array $familyTags): ?array
    {
        $best = null;
        $bestTheme = null;
        foreach ($familyTags as [$group, $name, $weight]) {
            if ($group === 'Monospace' && $weight >= 50) {
                return ['monospace', null];
            }
            if ($group === 'Theme') {
                if (in_array($name, self::DISPLAY_THEMES, true) && ($bestTheme === null || $weight > $bestTheme[2])) {
                    $bestTheme = [$group, $name, $weight];
                }

                continue;
            }
            if ($group !== 'Monospace' && ($best === null || $weight > $best[2])) {
                $best = [$group, $name, $weight];
            }
        }

        if ($bestTheme !== null && ($best === null || $bestTheme[2] > $best[2])) {
            return $bestTheme[1] === 'Brush' ? ['script', 'Brush'] : ['display', self::SUBCATEGORY_NAMES[$bestTheme[1]] ?? $bestTheme[1]];
        }
        if ($best === null) {
            return null;
        }

        $category = ['Sans' => 'sans-serif', 'Serif' => 'serif', 'Slab' => 'slab-serif', 'Script' => 'script'][$best[0]];

        return [$category, self::SUBCATEGORY_NAMES[$best[1]] ?? $best[1]];
    }

    // Themes that change the letters enough to make a font "display".
    // Techno and Shaded are left out: most of those fonts read as plain
    // sans or serif with a mood.
    private const DISPLAY_THEMES = [
        'Art Deco', 'Art Nouveau', 'Blackletter', 'Blobby', 'Brush', 'Distressed', 'Inline',
        'Medieval', 'Pixel', 'Stencil', 'Tuscan', 'Wacky', 'Woodtype',
    ];

    // ──────────────────────────────────────────────
    // 5. SUBCATEGORY_NAMES
    // ──────────────────────────────────────────────
    // Google's names are type-history terms. Kept where designers know
    // them (Didone, Clarendon), simplified where they don't.
    private const SUBCATEGORY_NAMES = [
        'Neo Grotesque' => 'Neo grotesque',
        'Old Style Garalde' => 'Old style',
        'Humanist Venetian' => 'Humanist',
        'Fat Face' => 'Fat face',
        'Upright Script' => 'Upright',
        'Informal' => 'Casual',
        'Art Deco' => 'Art deco',
        'Art Nouveau' => 'Art nouveau',
    ];
}
