<?php

/**
 * FontCategory
 *
 * The 6 font categories designers search by (spec 012), and the cheap
 * rules that guess one without AI: words in the font's name, the CSS
 * generic fallback of its stack, and well-known system fonts.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. CATEGORIES      - slug => label, in display order
 * 2. SOURCES         - where an answer came from, strongest first
 * 3. outranks()      - may a new answer replace the stored one?
 * 4. fromName()      - "JetBrains Mono" => monospace, "Roboto Slab" => slab-serif
 * 5. fromFallback()  - "serif", "sans-serif", "cursive"... => category
 * 6. label()         - "Sans serif" for "sans-serif"
 * ---------------------------------------------------------
 *
 * @see App\Services\Fonts\FontCategorizer - applies these rules in order
 * @see App\Services\Fonts\GoogleFontTags  - the stronger, data-based rule
 */

namespace App\Support\Fonts;

class FontCategory
{
    // ──────────────────────────────────────────────
    // 1. CATEGORIES
    // ──────────────────────────────────────────────
    // The slug is used in URLs (/fonts/category/serif) and never changes.
    public const CATEGORIES = [
        'sans-serif' => 'Sans serif',
        'serif' => 'Serif',
        'slab-serif' => 'Slab serif',
        'monospace' => 'Monospace',
        'script' => 'Script and handwritten',
        'display' => 'Display',
    ];

    // ──────────────────────────────────────────────
    // 2. SOURCES
    // ──────────────────────────────────────────────
    // Strongest first. An editor's choice always wins; Google's own
    // classification beats our guesses; the AI is last because it only
    // runs when everything else failed or was weak.
    public const SOURCES = ['editor', 'google', 'name', 'ai', 'css'];

    // ──────────────────────────────────────────────
    // 3. outranks()
    // ──────────────────────────────────────────────
    // True when an answer from $new may replace one from $current.
    // Example: outranks('google', 'css') is true, outranks('css', 'ai') is
    // false. The same source may refresh its own answer.
    public static function outranks(string $new, ?string $current): bool
    {
        if ($current === null) {
            return true;
        }

        $newRank = array_search($new, self::SOURCES, true);
        $currentRank = array_search($current, self::SOURCES, true);

        return $newRank !== false && ($currentRank === false || $newRank <= $currentRank);
    }

    // ──────────────────────────────────────────────
    // 4. fromName()
    // ──────────────────────────────────────────────
    // Type designers put the category in many names: "GT America Mono",
    // "Roboto Slab", "Noto Serif", "Brush Script". Checked as whole words,
    // most specific first, so "Sans Serif" is sans and not serif.
    private const NAME_WORDS = [
        ['/\b(mono|monospace|code)\b/i', 'monospace', null],
        ['/\bslab\b/i', 'slab-serif', null],
        ['/\bsans\b/i', 'sans-serif', null],
        ['/\b(grotesk|grotesque)\b/i', 'sans-serif', 'Grotesque'],
        ['/\bserif\b/i', 'serif', null],
        ['/\b(script|hand|handwriting|marker)\b/i', 'script', null],
    ];

    /** @return array{0: string, 1: string|null}|null category and subcategory */
    public static function fromName(string $name): ?array
    {
        foreach (self::NAME_WORDS as [$pattern, $category, $subcategory]) {
            if (preg_match($pattern, $name) === 1) {
                return [$category, $subcategory];
            }
        }

        return self::SYSTEM_FONTS[strtolower($name)] ?? null;
    }

    // Common operating system fonts, so they get a category too (they are
    // kept out of the Font filter, but style guides still show them).
    private const SYSTEM_FONTS = [
        'arial' => ['sans-serif', 'Neo grotesque'],
        'helvetica' => ['sans-serif', 'Neo grotesque'],
        'helvetica neue' => ['sans-serif', 'Neo grotesque'],
        'segoe ui' => ['sans-serif', 'Humanist'],
        'sf pro' => ['sans-serif', 'Neo grotesque'],
        'sf pro display' => ['sans-serif', 'Neo grotesque'],
        'sf pro text' => ['sans-serif', 'Neo grotesque'],
        'system-ui' => ['sans-serif', null],
        '-apple-system' => ['sans-serif', null],
        'verdana' => ['sans-serif', 'Humanist'],
        'tahoma' => ['sans-serif', 'Humanist'],
        'trebuchet ms' => ['sans-serif', 'Humanist'],
        'times' => ['serif', 'Transitional'],
        'times new roman' => ['serif', 'Transitional'],
        'georgia' => ['serif', 'Transitional'],
        'courier' => ['monospace', null],
        'courier new' => ['monospace', null],
        'menlo' => ['monospace', null],
        'monaco' => ['monospace', null],
        'consolas' => ['monospace', null],
    ];

    // ──────────────────────────────────────────────
    // 5. fromFallback()
    // ──────────────────────────────────────────────
    // Sites write "Söhne, sans-serif": the last word is what the browser
    // shows when Söhne is missing, so it says roughly what Söhne looks
    // like. Weak (a display font often falls back to sans-serif), so it
    // only fills an empty category and the AI may correct it.
    public static function fromFallback(?string $fallback): ?string
    {
        return match (strtolower(trim((string) $fallback))) {
            'sans-serif', 'system-ui', 'ui-sans-serif', '-apple-system', 'blinkmacsystemfont', 'ui-rounded' => 'sans-serif',
            'serif', 'ui-serif' => 'serif',
            'monospace', 'ui-monospace' => 'monospace',
            'cursive' => 'script',
            'fantasy' => 'display',
            default => null,
        };
    }

    // ──────────────────────────────────────────────
    // 6. label()
    // ──────────────────────────────────────────────
    public static function label(?string $category): ?string
    {
        return $category === null ? null : (self::CATEGORIES[$category] ?? null);
    }
}
