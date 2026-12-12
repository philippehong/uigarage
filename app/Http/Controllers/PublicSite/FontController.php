<?php

/**
 * FontController
 *
 * The public page of one font at /fonts/{font} (spec 006, US5): its
 * name, source, live text samples from a site that uses it, and the
 * websites using it, newest first, 24 per page. Good for search ("sites
 * using Inter") and reached from style guides and the Font filter.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke()  - 404 rules, the sites list, the page props, category and
 *                  similar fonts (spec 012)
 * 2. specimen()  - text styles set in the font, from the newest guide
 * 3. seo()       - title, description, noindex under 3 sites
 * ---------------------------------------------------------
 *
 * @see resources/js/pages/fonts/show.tsx
 * @see App\Models\Font
 */

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Http\Presenters\SiteCardPresenter;
use App\Models\Font;
use App\Models\Page;
use App\Models\Website;
use App\Models\WebsiteStyleGuide;
use App\Services\PublicSite\FontLibrary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

class FontController extends Controller
{
    // A font page with fewer sites is thin content: noindex. Public so
    // the sitemap (SitemapUrls) uses the same number.
    public const INDEX_THRESHOLD = 3;

    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    // System fonts (Arial, -apple-system) say nothing about a design, and
    // a font only on sites still in review must not leak them: both 404.
    public function __invoke(Font $font, FontLibrary $library): Response
    {
        abort_if($font->is_system, 404);

        // Websites with at least one public page that uses the font.
        $usingFont = Page::query()
            ->publiclyVisible()
            ->whereHas('fonts', fn (Builder $fonts) => $fonts->whereKey($font->id))
            ->select('pages.website_id')
            ->toBase();

        /** @var LengthAwarePaginator<int, Website> $paginator */
        $paginator = Website::query()
            ->published()
            ->whereIn('websites.id', $usingFont)
            ->with(['industry', 'pages' => fn ($pages) => $pages->publiclyVisible()->with('pageType')])
            ->orderByDesc('websites.published_at')
            ->orderByDesc('websites.id')
            ->paginate((int) config('uigarage.public.per_page'));

        abort_if($paginator->total() === 0, 404);

        return Inertia::render('fonts/show', [
            'font' => [
                'name' => $font->name,
                'slug' => $font->slug,
                'source' => Font::SOURCE_LABELS[$font->source] ?? 'Other',
                // The raw source and weights let the page load the font
                // from an open font service for the live samples.
                'sourceKey' => $font->source,
                'sourceUrl' => $font->source_url,
                'specimen' => $this->specimen($font, $paginator->getCollection()->modelKeys()),
                'pagesHref' => route('pages.index', ['font' => $font->slug]),
                // Spec 012: "Sans serif / Neo grotesque", linking to the
                // category page. Null until the font has a category.
                'category' => $font->category === null ? null : [
                    'label' => $font->categoryLabel(),
                    'subcategory' => $font->subcategory,
                    'href' => route('fonts.category', ['category' => $font->category]),
                ],
            ],
            'similar' => $library->similar($font)->map(fn (Font $other) => [
                'name' => $other->name,
                'slug' => $other->slug,
                'href' => route('fonts.show', ['font' => $other->slug]),
                'sites' => (int) $other->getAttribute('sites'),
                'subcategory' => $other->subcategory,
                'sourceKey' => $other->source,
            ])->values()->all(),
            'sites' => [
                'items' => $paginator->getCollection()->map(fn (Website $website) => SiteCardPresenter::present($website, $website->pages))->values()->all(),
                'total' => $paginator->total(),
                'currentPage' => $paginator->currentPage(),
                'lastPage' => $paginator->lastPage(),
                'prevUrl' => $paginator->previousPageUrl(),
                'nextUrl' => $paginator->nextPageUrl(),
            ],
            'seo' => $this->seo($font, $paginator),
        ]);
    }

    // ──────────────────────────────────────────────
    // 2. specimen()
    // ──────────────────────────────────────────────
    // Text styles set in this font (headline, body), from the newest
    // style guide of a site on this page. The page sets them as live
    // text, replacing the image crops that often came out cut or empty.
    // Null when no guide uses the font yet.
    /**
     * @param  array<int, int|string>  $websiteIds
     * @return array{website: string, weights: list<int>, roles: list<array<string, mixed>>}|null
     */
    private function specimen(Font $font, array $websiteIds): ?array
    {
        $guides = WebsiteStyleGuide::query()
            ->whereIn('website_id', $websiteIds)
            ->with('website')
            ->latest('updated_at')
            ->get();

        foreach ($guides as $guide) {
            $roles = [];
            foreach ((array) ($guide->data['type_scale'] ?? []) as $role) {
                if (! is_array($role) || ($role['font'] ?? null) !== $font->name || ! is_string($role['sample'] ?? null)) {
                    continue;
                }
                $roles[] = [
                    'role' => (string) ($role['role'] ?? ''),
                    'size' => (int) ($role['size'] ?? 16),
                    'weight' => (int) ($role['weight'] ?? 400),
                    'line_height' => isset($role['line_height']) ? (float) $role['line_height'] : null,
                    'letter_spacing' => (float) ($role['letter_spacing'] ?? 0),
                    'case' => ($role['case'] ?? null) === 'uppercase' ? 'uppercase' : null,
                    'sample' => $role['sample'],
                ];
            }

            if ($roles !== []) {
                return [
                    'website' => $guide->website->name,
                    'weights' => $this->weights($guide->data, $font),
                    // Three styles show the range without a long page.
                    'roles' => array_slice($roles, 0, 3),
                ];
            }
        }

        return null;
    }

    // The weights the guide recorded for this font, used to load it.
    /**
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    private function weights(array $data, Font $font): array
    {
        foreach ((array) ($data['fonts'] ?? []) as $entry) {
            if (is_array($entry) && ($entry['name'] ?? null) === $font->name) {
                return array_values(array_map('intval', (array) ($entry['weights'] ?? [])));
            }
        }

        return [];
    }

    // ──────────────────────────────────────────────
    // 3. seo()
    // ──────────────────────────────────────────────
    /**
     * @param  LengthAwarePaginator<int, Website>  $paginator
     * @return array<string, mixed>
     */
    private function seo(Font $font, LengthAwarePaginator $paginator): array
    {
        $base = route('fonts.show', ['font' => $font->slug]);
        $count = $paginator->total();

        return [
            'title' => "Websites using {$font->name}",
            'description' => "{$count} real ".($count === 1 ? 'website uses' : 'websites use')." the {$font->name} font. See how they set it, with every page split into sections.",
            'canonical' => $paginator->currentPage() > 1 ? "{$base}?page={$paginator->currentPage()}" : $base,
            'noindex' => $count < self::INDEX_THRESHOLD,
            'image' => null,
            'breadcrumbs' => [
                ['label' => 'Home', 'href' => route('home')],
                ['label' => 'Fonts', 'href' => route('fonts.index')],
                ['label' => $font->name, 'href' => null],
            ],
        ];
    }
}
