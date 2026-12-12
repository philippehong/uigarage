<?php

/**
 * FontCategorizer
 *
 * Gives every font a category (spec 012, US2). Free rules first, in trust
 * order, then the AI for what they could not settle. A weaker answer
 * never replaces a stronger one, and an editor's choice is never touched.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. categorize()      - rules for one font (Google tags, name, CSS fallback)
 * 2. needsAi()         - fonts with no answer or only a CSS guess
 * 3. aiRequest()       - the question for a list of fonts
 * 4. applyAiAnswer()   - store the AI's answers (only where still weak)
 * 5. setByEditor()     - an editor's choice, which then always wins
 * 6. store()           - write one answer if its source may replace the old one
 * ---------------------------------------------------------
 *
 * @see App\Support\Fonts\FontCategory      - categories and source order
 * @see App\Services\Fonts\GoogleFontTags   - Google's classification
 * @see App\Services\Fonts\PageFonts        - calls categorize() on every capture
 */

namespace App\Services\Fonts;

use App\Models\Font;
use App\Support\Fonts\FontCategory;
use Illuminate\Support\Collection;

class FontCategorizer
{
    public function __construct(private readonly GoogleFontTags $google) {}

    // ──────────────────────────────────────────────
    // 1. categorize()
    // ──────────────────────────────────────────────
    // $fallback is the CSS generic family at the end of the font's stack
    // on the page ("sans-serif"), when the station saw one.
    public function categorize(Font $font, ?string $fallback = null): void
    {
        if ($font->category_source === 'editor') {
            return;
        }

        if (($answer = $this->google->lookup($font->name)) !== null) {
            $this->store($font, $answer[0], $answer[1], 'google');

            return;
        }

        if (($answer = FontCategory::fromName($font->name)) !== null) {
            $this->store($font, $answer[0], $answer[1], 'name');

            return;
        }

        if (($category = FontCategory::fromFallback($fallback)) !== null) {
            $this->store($font, $category, null, 'css');
        }
    }

    // ──────────────────────────────────────────────
    // 2. needsAi()
    // ──────────────────────────────────────────────
    // System fonts are skipped: the rules know the common ones and the
    // rest never show in the Font filter.
    /**
     * @param  Collection<int, Font>  $fonts
     * @return Collection<int, Font>
     */
    public function needsAi(Collection $fonts): Collection
    {
        return $fonts
            ->filter(fn (Font $font) => ! $font->is_system && in_array($font->category_source, [null, 'css'], true))
            ->values();
    }

    // ──────────────────────────────────────────────
    // 3. aiRequest()
    // ──────────────────────────────────────────────
    // Same shape as the other AI steps: system, user, schema. The AI knows
    // most commercial fonts by name (Söhne, Tiempos, GT Walsheim); the CSS
    // fallback and where the font is used help with the rest.
    /**
     * @param  Collection<int, Font>  $fonts
     * @return array{system: string, user: string, schema: array<string, mixed>}|null
     */
    public function aiRequest(Collection $fonts): ?array
    {
        $fonts = $this->needsAi($fonts);
        if ($fonts->isEmpty()) {
            return null;
        }

        $facts = $fonts->map(fn (Font $font) => [
            'slug' => $font->slug,
            'name' => $font->name,
            'css_guess' => $font->category_source === 'css' ? $font->category : null,
        ])->all();

        return [
            'system' => 'You classify typefaces for a design inspiration library. For each font, give its category: '
                .implode(', ', array_keys(FontCategory::CATEGORIES))
                .'. "script" covers handwriting and calligraphic fonts. "display" is for decorative headline fonts that are not a plain sans, serif or slab. '
                .'Add a short subcategory when you know it (Geometric, Grotesque, Neo grotesque, Humanist, Rounded, Old style, Transitional, Didone, Handwritten, Formal...), else null. '
                .'css_guess is what the website\'s CSS fallback suggests; it is often right for sans and serif but wrong for display fonts. '
                .'If you do not know the font at all, answer with the css_guess, or sans-serif when there is none.',
            'user' => json_encode(['fonts' => $facts], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
            'schema' => [
                'type' => 'object',
                'required' => ['fonts'],
                'properties' => [
                    'fonts' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'required' => ['slug', 'category', 'subcategory'],
                            'properties' => [
                                'slug' => ['type' => 'string'],
                                'category' => ['type' => 'string', 'enum' => array_keys(FontCategory::CATEGORIES)],
                                'subcategory' => ['type' => ['string', 'null']],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    // ──────────────────────────────────────────────
    // 4. applyAiAnswer()
    // ──────────────────────────────────────────────
    // Example answer: {"fonts": [{"slug": "sohne", "category": "sans-serif", "subcategory": "Grotesque"}]}
    // Unknown slugs and categories are ignored. Returns how many fonts changed.
    /** @param array<string, mixed> $answer */
    public function applyAiAnswer(array $answer): int
    {
        $changed = 0;
        foreach ((array) ($answer['fonts'] ?? []) as $item) {
            $category = is_array($item) ? ($item['category'] ?? null) : null;
            if (! is_string($category) || ! array_key_exists($category, FontCategory::CATEGORIES)) {
                continue;
            }
            $font = Font::query()->where('slug', (string) ($item['slug'] ?? ''))->first();
            $subcategory = is_string($item['subcategory'] ?? null) ? mb_substr(trim($item['subcategory']), 0, 40) : null;
            if ($font !== null && $this->store($font, $category, $subcategory ?: null, 'ai')) {
                $changed++;
            }
        }

        return $changed;
    }

    // ──────────────────────────────────────────────
    // 5. setByEditor()
    // ──────────────────────────────────────────────
    // A null category hands the font back to the rules.
    public function setByEditor(Font $font, ?string $category, ?string $subcategory): void
    {
        if ($category === null) {
            $font->update(['category' => null, 'subcategory' => null, 'category_source' => null]);
            $this->categorize($font);

            return;
        }

        $font->update(['category' => $category, 'subcategory' => $subcategory, 'category_source' => 'editor']);
    }

    // ──────────────────────────────────────────────
    // 6. store()
    // ──────────────────────────────────────────────
    private function store(Font $font, string $category, ?string $subcategory, string $source): bool
    {
        if (! FontCategory::outranks($source, $font->category_source)) {
            return false;
        }
        // The same answer again is not a change (keeps updated_at honest).
        if ($font->category === $category && $font->subcategory === $subcategory && $font->category_source === $source) {
            return false;
        }

        $font->update(['category' => $category, 'subcategory' => $subcategory, 'category_source' => $source]);

        return true;
    }
}
