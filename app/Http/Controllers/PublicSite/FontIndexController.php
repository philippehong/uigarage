<?php

/**
 * FontIndexController
 *
 * Browse fonts by category (spec 012, US3):
 *   /fonts                     - every category, its fonts as chips
 *   /fonts/category/{category} - one category, grouped by subcategory
 * Each font links to its page (/fonts/{font}) with the sites using it.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. index()    - all categories
 * 2. category() - one category (404 for an unknown or empty one)
 * 3. present()  - one font for the page
 * 4. seo()      - titles, descriptions, breadcrumbs
 * ---------------------------------------------------------
 *
 * @see resources/js/pages/fonts/index.tsx
 * @see App\Services\PublicSite\FontLibrary
 */

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Models\Font;
use App\Services\PublicSite\FontLibrary;
use App\Support\Fonts\FontCategory;
use Inertia\Inertia;
use Inertia\Response;

class FontIndexController extends Controller
{
    public function __construct(private readonly FontLibrary $library) {}

    // ──────────────────────────────────────────────
    // 1. index()
    // ──────────────────────────────────────────────
    // One group per category. Fonts no rule or AI could place yet go
    // under "Other" at the end, so nothing is hidden.
    public function index(): Response
    {
        $fonts = $this->library->fonts();
        $groups = $fonts
            ->groupBy(fn (Font $font) => $font->category ?? 'other')
            ->map(fn ($group, $slug) => [
                'slug' => (string) $slug,
                'label' => FontCategory::label((string) $slug) ?? 'Other',
                'href' => array_key_exists((string) $slug, FontCategory::CATEGORIES) ? route('fonts.category', ['category' => $slug]) : null,
                'fonts' => $group->map(fn (Font $font) => $this->present($font))->values()->all(),
            ])
            ->values()
            ->all();

        return Inertia::render('fonts/index', [
            'categories' => $this->categoryLinks(),
            'activeCategory' => null,
            'groups' => $groups,
            'total' => $fonts->count(),
            'seo' => $this->seo(null, $fonts->count()),
        ]);
    }

    // ──────────────────────────────────────────────
    // 2. category()
    // ──────────────────────────────────────────────
    // Groups by subcategory (Geometric, Grotesque...), fonts with none
    // under "More {category}" at the end.
    public function category(string $category): Response
    {
        abort_unless(array_key_exists($category, FontCategory::CATEGORIES), 404);
        $fonts = $this->library->fonts($category);
        abort_if($fonts->isEmpty(), 404);

        $label = (string) FontCategory::label($category);
        $groups = $fonts
            ->sortBy(fn (Font $font) => $font->subcategory === null ? 1 : 0)
            ->groupBy(fn (Font $font) => $font->subcategory ?? '')
            ->map(fn ($group, $subcategory) => [
                'slug' => (string) $subcategory,
                'label' => $subcategory === '' ? "More {$label}" : (string) $subcategory,
                'href' => null,
                'fonts' => $group->map(fn (Font $font) => $this->present($font))->values()->all(),
            ])
            ->values()
            ->all();

        return Inertia::render('fonts/index', [
            'categories' => $this->categoryLinks(),
            'activeCategory' => $category,
            'groups' => $groups,
            'total' => $fonts->count(),
            'seo' => $this->seo($category, $fonts->count()),
        ]);
    }

    /** @return list<array{slug: string, label: string, count: int, href: string}> */
    private function categoryLinks(): array
    {
        return array_map(
            fn (array $category) => [...$category, 'href' => route('fonts.category', ['category' => $category['slug']])],
            $this->library->categories(),
        );
    }

    // ──────────────────────────────────────────────
    // 3. present()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    private function present(Font $font): array
    {
        return [
            'name' => $font->name,
            'slug' => $font->slug,
            'href' => route('fonts.show', ['font' => $font->slug]),
            'sites' => (int) $font->getAttribute('sites'),
            'subcategory' => $font->subcategory,
            // Lets the page show the name in the font itself when it can
            // be loaded from an open service (Google, Fontshare).
            'sourceKey' => $font->source,
        ];
    }

    // ──────────────────────────────────────────────
    // 4. seo()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    private function seo(?string $category, int $count): array
    {
        $label = FontCategory::label($category);
        $crumbs = [['label' => 'Home', 'href' => route('home')], ['label' => 'Fonts', 'href' => $category === null ? null : route('fonts.index')]];
        if ($label !== null) {
            $crumbs[] = ['label' => $label, 'href' => null];
        }

        return [
            'title' => $label === null ? 'Fonts used on real websites' : "{$label} fonts used on real websites",
            'description' => $label === null
                ? "Browse {$count} fonts by category (sans serif, serif, slab, monospace, script, display) and see the websites that use each one."
                : "{$count} ".strtolower($label).' fonts used on real websites, grouped by style. Open one to see every site that uses it.',
            'canonical' => $category === null ? route('fonts.index') : route('fonts.category', ['category' => $category]),
            // A short list is thin content until the library grows.
            'noindex' => $count < FontController::INDEX_THRESHOLD,
            'image' => null,
            'breadcrumbs' => $crumbs,
        ];
    }
}
