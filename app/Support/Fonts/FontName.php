<?php

/**
 * FontName
 *
 * Turns the many spellings of one font into one name and slug, and says
 * whether a family is a system or generic font. "Inter var",
 * "InterVariable", "__Inter_a1b2c3" (Next.js) and "Inter SemiBold" are
 * all "Inter" (research R3).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. SYSTEM      - generic and operating system families
 * 2. normalise() - the clean family name, or null when nothing is left
 * 3. slug()      - URL slug of the clean name
 * 4. isSystem()  - true for system-ui, Arial, Helvetica, serif...
 * 5. isIconFont()- Font Awesome, Material Icons... never stored
 * ---------------------------------------------------------
 *
 * @see specs/006-site-style-guide/research.md R3
 */

namespace App\Support\Fonts;

use Illuminate\Support\Str;

class FontName
{
    // ──────────────────────────────────────────────
    // 1. SYSTEM
    // ──────────────────────────────────────────────
    // Lowercase. A font on this list is never a web font a site chose
    // to load, so it is kept out of the Font filter (spec US2).
    private const SYSTEM = [
        'system-ui', '-apple-system', 'blinkmacsystemfont', 'ui-sans-serif', 'ui-serif', 'ui-monospace', 'ui-rounded',
        'sans-serif', 'serif', 'monospace', 'cursive', 'fantasy', 'math', 'emoji',
        'arial', 'helvetica', 'helvetica neue', 'segoe ui', 'roboto', 'times', 'times new roman', 'georgia',
        'verdana', 'tahoma', 'trebuchet ms', 'courier', 'courier new', 'menlo', 'monaco', 'consolas',
        'sf pro', 'sf pro display', 'sf pro text', 'sf mono', 'apple color emoji', 'segoe ui emoji',
        'noto sans', 'ubuntu', 'cantarell', 'oxygen', 'liberation sans',
    ];

    // Weight words that, at the end of a family name, describe one face
    // of the font and not a separate family ("Inter SemiBold").
    private const WEIGHT_WORDS = [
        'thin', 'hairline', 'extralight', 'extra light', 'ultralight', 'light', 'regular', 'book', 'normal',
        'medium', 'semibold', 'semi bold', 'demibold', 'demi bold', 'bold', 'extrabold', 'extra bold',
        'ultrabold', 'black', 'heavy', 'italic',
    ];

    // ──────────────────────────────────────────────
    // 2. normalise()
    // ──────────────────────────────────────────────
    public static function normalise(?string $raw): ?string
    {
        $name = trim(str_replace(['"', "'"], '', (string) $raw));
        if ($name === '') {
            return null;
        }

        // Next.js: "__Inter_a1b2c3" and "__Inter_Fallback_a1b2c3". The
        // fallback is a stand-in for the real font, so it is dropped.
        if (preg_match('/^__(.+?)(_Fallback)?_[0-9a-f]{5,}$/i', $name, $match)) {
            if (($match[2] ?? '') !== '') {
                return null;
            }
            $name = str_replace('_', ' ', $match[1]);
        }

        // "InterVariable", "Inter var", "Inter VF" are the variable file.
        $name = (string) preg_replace('/(\s*(var|variable|vf)|Variable)$/i', '', $name);

        // Trailing weight words, longest first ("extra bold" before "bold").
        $words = self::WEIGHT_WORDS;
        usort($words, fn (string $a, string $b) => strlen($b) <=> strlen($a));
        do {
            $before = $name;
            foreach ($words as $word) {
                $name = (string) preg_replace('/\s+'.preg_quote($word, '/').'$/i', '', $name);
            }
        } while ($name !== $before);

        $name = trim((string) preg_replace('/\s+/', ' ', $name));

        return $name === '' ? null : $name;
    }

    // ──────────────────────────────────────────────
    // 3. slug()
    // ──────────────────────────────────────────────
    public static function slug(string $name): string
    {
        return Str::slug(Str::ascii($name));
    }

    // ──────────────────────────────────────────────
    // 4. isSystem()
    // ──────────────────────────────────────────────
    public static function isSystem(string $name): bool
    {
        return in_array(mb_strtolower($name), self::SYSTEM, true);
    }

    // ──────────────────────────────────────────────
    // 5. isIconFont()
    // ──────────────────────────────────────────────
    // Icon fonts draw symbols, not text, so they are not a type choice.
    public static function isIconFont(string $name): bool
    {
        return (bool) preg_match('/icon|awesome|glyph|material symbols|dashicons|ionicons/i', $name);
    }
}
