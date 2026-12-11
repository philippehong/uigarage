<?php

/**
 * SiteBrowseController
 *
 * The Sites list at /sites (spec 004): every published website with at
 * least one public page, with a search box and the same filters as the
 * Pages list. A site is listed when one of its pages matches all the
 * filters, so "Pricing + Blue" means "has a blue pricing page".
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke() - filter, paginate, render
 * 2. seo()      - title, description, canonical, noindex, breadcrumbs
 * ---------------------------------------------------------
 *
 * @see App\Services\PublicSite\BrowseFilters      - the shared filters
 * @see App\Http\Presenters\WebsiteCardPresenter   - the card shape
 * @see resources/js/pages/sites/index.tsx         - the page
 */

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Http\Presenters\WebsiteCardPresenter;
use App\Models\Website;
use App\Services\PublicSite\BrowseFilters;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

class SiteBrowseController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    // The filters work on pages; the list is the websites those pages
    // belong to. Counts in the filter menus count websites, not pages.
    public function __invoke(Request $request): Response
    {
        $filters = BrowseFilters::fromQuery($request, countBy: BrowseFilters::COUNT_SITES);
        $matchingSites = $filters->apply($filters->baseQuery())->select('pages.website_id')->toBase();

        /** @var LengthAwarePaginator<int, Website> $paginator */
        $paginator = Website::query()
            ->published()
            ->whereIn('websites.id', $matchingSites)
            ->with('industry')
            ->withCount(['pages as public_pages_count' => fn ($pages) => $pages->publiclyVisible()])
            ->orderByDesc('websites.published_at')
            ->orderByDesc('websites.id')
            ->paginate((int) config('uigarage.public.per_page'))
            ->withQueryString();

        $websites = $paginator->getCollection();
        $covers = WebsiteCardPresenter::covers($websites);

        return Inertia::render('sites/index', [
            'sites' => [
                'items' => $websites->map(fn (Website $website) => WebsiteCardPresenter::present($website, $covers->get($website->id)))->values()->all(),
                'total' => $paginator->total(),
                'currentPage' => $paginator->currentPage(),
                'lastPage' => $paginator->lastPage(),
                'prevUrl' => $paginator->previousPageUrl(),
                'nextUrl' => $paginator->nextPageUrl(),
            ],
            'filters' => [
                'active' => $filters->active(),
                'options' => $filters->options(),
                'types' => $filters->typeOptions(),
            ],
            'search' => $filters->search,
            'seo' => $this->seo($filters, $paginator),
        ]);
    }

    // ──────────────────────────────────────────────
    // 2. seo()
    // ──────────────────────────────────────────────
    // Same rules as the Pages list: filtered or thin lists are noindex.
    /**
     * @param  LengthAwarePaginator<int, Website>  $paginator
     * @return array<string, mixed>
     */
    private function seo(BrowseFilters $filters, LengthAwarePaginator $paginator): array
    {
        $base = route('sites.index');

        return [
            'title' => 'Websites with real pages, split into sections',
            'description' => 'Browse real websites by industry, style and color. Open any site to see its pages with every section outlined and tagged.',
            'canonical' => $paginator->currentPage() > 1 ? "{$base}?page={$paginator->currentPage()}" : $base,
            'noindex' => $filters->isFiltered() || $paginator->total() < (int) config('uigarage.public.index_threshold'),
            'image' => null,
            'breadcrumbs' => [
                ['label' => 'Home', 'href' => route('home')],
                ['label' => 'Sites', 'href' => null],
            ],
        ];
    }
}
