<?php

/**
 * SectionText
 *
 * Builds a section's search_text: every word the section shows, in one
 * string the text search can match (spec 006, US3, research R9).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. MAX_LENGTH - the cap, well under the TEXT column's 64 KB
 * 2. build()    - title, description, copy, layout text, station text
 * 3. strings()  - every string under a key, walking nested arrays
 * 4. join()     - collapse spaces, skip repeats, cap
 * ---------------------------------------------------------
 *
 * @see App\Models\Section                     - fills search_text on save
 * @see App\Console\Commands\IndexSectionText  - fills older sections
 * @see station/lib/text.mjs                   - structured_data.text
 */

namespace App\Support;

use App\Models\Section;
use Illuminate\Support\Str;

class SectionText
{
    // ──────────────────────────────────────────────
    // 1. MAX_LENGTH
    // ──────────────────────────────────────────────
    public const MAX_LENGTH = 12000;

    // Layout tree keys that hold words a reader sees. Styles, boxes and
    // image addresses are left out: nobody searches for "#635bff".
    private const LAYOUT_KEYS = ['text', 'alt', 'label'];

    // ──────────────────────────────────────────────
    // 2. build()
    // ──────────────────────────────────────────────
    // Headings come first, so a snippet near the start of the text reads
    // like the section. The station's full text comes next; the layout
    // tree only adds what is not in it yet. Sections captured before the station sent
    // `structured_data.text` still get their words from the layout tree
    // and the copy, so nothing needs to be captured again.
    public static function build(Section $section): string
    {
        $data = $section->structured_data ?? [];
        $copy = is_array($data['copy'] ?? null) ? $data['copy'] : [];

        return self::join([
            $section->title,
            ...self::strings($copy['headings'] ?? []),
            ...self::strings($copy),
            $section->description,
            is_string($data['text'] ?? null) ? $data['text'] : null,
            ...self::strings($data['layout']['tree'] ?? [], self::LAYOUT_KEYS),
        ]);
    }

    // ──────────────────────────────────────────────
    // 3. strings()
    // ──────────────────────────────────────────────
    // With `$keys`, only strings stored under those keys are kept (for the
    // layout tree). Without, every string is kept (for the copy).
    /**
     * @param  list<string>|null  $keys
     * @return list<string>
     */
    public static function strings(mixed $value, ?array $keys = null, ?string $key = null): array
    {
        if (is_string($value)) {
            return $keys === null || in_array($key, $keys, true) ? [$value] : [];
        }

        if (! is_array($value)) {
            return [];
        }

        $found = [];
        foreach ($value as $childKey => $child) {
            $found = [...$found, ...self::strings($child, $keys, is_string($childKey) ? $childKey : $key)];
        }

        return $found;
    }

    // ──────────────────────────────────────────────
    // 4. join()
    // ──────────────────────────────────────────────
    // A heading also appears in the layout tree and the station text. It
    // is kept once, so it does not crowd the snippet or the index.
    /** @param  array<int, string|null>  $parts */
    public static function join(array $parts): string
    {
        $text = '';
        $lower = '';

        foreach ($parts as $part) {
            $clean = trim((string) preg_replace('/\s+/u', ' ', (string) $part));

            if ($clean === '' || str_contains($lower, Str::lower($clean))) {
                continue;
            }

            $text = $text === '' ? $clean : "{$text} {$clean}";
            $lower = Str::lower($text);

            if (mb_strlen($text) >= self::MAX_LENGTH) {
                break;
            }
        }

        return Str::limit($text, self::MAX_LENGTH, '');
    }
}
