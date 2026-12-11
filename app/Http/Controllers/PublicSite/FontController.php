<?php

/**
 * FontController
 *
 * The public page of one font at /fonts/{font} (spec 006, US5): its
 * name, source, a specimen cut from a site that uses it, and the
 * websites using it, newest first, 24 per page. Good for search ("sites
 * using Inter") and reached from style guides and the Font filter.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke()  - 404 rules, the sites list, the page props
 * 2. specimen()  - a specimen image from the newest guide that has one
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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

class FontController extends Controller
{
    // A font page with fewer sites is thin content: noindex.
    private const INDEX_THRESHOLD = 3;

    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    // System fonts (Arial, -apple-system) say nothing about a design, and
    // a font only on sites still in review must not leak them: both 404.
    public function __invoke(Font $font): Response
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
                'sourceUrl' => $font->source_url,
                'specimen' => $this->specimen($font, $paginator->getCollection()->modelKeys()),
                'pagesHref' => route('pages.index', ['font' => $font->slug]),
            ],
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
    // Style guides already cut a specimen per type role (headline, body).
    // The first one set in this font, from the sites on this page, is
    // shown. Null when no guide has one yet.
    /**
     * @param  array<int, int|string>  $websiteIds
     * @return array{src: string, website: string}|null
     */
    private function specimen(Font $font, array $websiteIds): ?array
    {
        $guides = WebsiteStyleGuide::query()
            ->whereIn('website_id', $websiteIds)
            ->with('website')
            ->latest('updated_at')
            ->get();

        foreach ($guides as $guide) {
            foreach ((array) ($guide->data['type_scale'] ?? []) as $role) {
                if (is_array($role) && ($role['font'] ?? null) === $font->name && is_string($role['specimen'] ?? null)) {
                    return ['src' => $role['specimen'], 'website' => $guide->website->name];
                }
            }
        }

        return null;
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
                ['label' => 'Fonts', 'href' => null],
                ['label' => $font->name, 'href' => null],
            ],
        ];
    }
}
