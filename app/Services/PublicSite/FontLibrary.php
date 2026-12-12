<?php

/**
 * FontLibrary
 *
 * The fonts people can browse on /fonts (spec 012, US3-US4): every font
 * used on a published page, with how many websites use it. System fonts
 * (Arial, -apple-system) are left out, like on the font pages.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. fonts()       - public fonts with site counts, optionally one category
 * 2. categories()  - each category with its number of fonts
 * 3. similar()     - up to N fonts in the same subcategory, else category
 * 4. siteCounts()  - font id => number of published websites using it
 * ---------------------------------------------------------
 *
 * @see App\Http\Controllers\PublicSite\FontIndexController - /fonts pages
 * @see App\Http\Controllers\PublicSite\FontController      - similar fonts
 */

namespace App\Services\PublicSite;

use App\Models\Font;
use App\Models\Page;
use App\Support\Fonts\FontCategory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class FontLibrary
{
    /** @var array<int, int>|null cached for one request */
    private ?array $counts = null;

    // ──────────────────────────────────────────────
    // 1. fonts()
    // ──────────────────────────────────────────────
    // Sorted by category, then by most used, so the best known fonts of a
    // category come first. Each font gets a `sites` attribute.
    /** @return Collection<int, Font> */
    public function fonts(?string $category = null): Collection
    {
        $counts = $this->siteCounts();
        $order = array_flip(array_keys(FontCategory::CATEGORIES));

        $fonts = Font::query()
            ->whereIn('id', array_keys($counts))
            ->when($category !== null, fn ($query) => $query->where('category', $category))
            ->get();

        foreach ($fonts as $font) {
            $font->setAttribute('sites', $counts[$font->id] ?? 0);
        }

        return $fonts
            ->sortBy([
                fn (Font $a, Font $b) => ($order[$a->category ?? ''] ?? 99) <=> ($order[$b->category ?? ''] ?? 99),
                fn (Font $a, Font $b) => $b->getAttribute('sites') <=> $a->getAttribute('sites'),
                fn (Font $a, Font $b) => strcasecmp($a->name, $b->name),
            ])
            ->values();
    }

    // ──────────────────────────────────────────────
    // 2. categories()
    // ──────────────────────────────────────────────
    // Only categories with at least one public font, in display order.
    /** @return list<array{slug: string, label: string, count: int}> */
    public function categories(): array
    {
        $perCategory = $this->fonts()->countBy(fn (Font $font) => $font->category ?? '');

        $categories = [];
        foreach (FontCategory::CATEGORIES as $slug => $label) {
            if (($perCategory[$slug] ?? 0) > 0) {
                $categories[] = ['slug' => $slug, 'label' => $label, 'count' => (int) $perCategory[$slug]];
            }
        }

        return $categories;
    }

    // ──────────────────────────────────────────────
    // 3. similar()
    // ──────────────────────────────────────────────
    // "Fonts like Inter": the same subcategory (Neo grotesque) first, then
    // the rest of the category, most used first. Empty for a font with no
    // category yet.
    /** @return Collection<int, Font> */
    public function similar(Font $font, int $limit = 8): Collection
    {
        if ($font->category === null) {
            return new Collection;
        }

        $others = $this->fonts($font->category)->reject(fn (Font $other) => $other->id === $font->id);
        [$same, $rest] = $others->partition(fn (Font $other) => $font->subcategory !== null && $other->subcategory === $font->subcategory);

        return $same->concat($rest)->take($limit)->values();
    }

    // ──────────────────────────────────────────────
    // 4. siteCounts()
    // ──────────────────────────────────────────────
    /** @return array<int, int> */
    private function siteCounts(): array
    {
        if ($this->counts !== null) {
            return $this->counts;
        }

        $publicPages = Page::query()->publiclyVisible()->select('pages.id')->toBase();

        $this->counts = DB::table('font_page')
            ->join('pages', 'pages.id', '=', 'font_page.page_id')
            ->join('fonts', 'fonts.id', '=', 'font_page.font_id')
            ->where('fonts.is_system', false)
            ->whereIn('font_page.page_id', $publicPages)
            ->groupBy('font_page.font_id')
            ->selectRaw('font_page.font_id as font_id, count(distinct pages.website_id) as total')
            ->pluck('total', 'font_id')
            ->map(fn ($total) => (int) $total)
            ->all();

        return $this->counts;
    }
}
