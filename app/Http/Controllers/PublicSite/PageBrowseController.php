<?php

/**
 * PageBrowseController
 *
 * The page browse list at /pages and /pages/{page-type} (spec 002, US1).
 * Only publicly visible pages, 24 per page, newest first, with the top
 * filter bar.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke() - filter, paginate, render
 * 2. seo()      - title, description, canonical, noindex, breadcrumbs
 * ---------------------------------------------------------
 *
 * @see App\Services\PublicSite\BrowseFilters
 * @see resources/js/pages/pages/index.tsx - the page
 * @see specs/002-page-first-browsing/contracts/public-routes.md
 */

namespace App\Http\Controllers\PublicSite;

use App\Enums\Device;
use App\Http\Controllers\Controller;
use App\Http\Presenters\PageCardPresenter;
use App\Models\Page;
use App\Models\PageType;
use App\Services\PublicSite\BrowseFilters;
use App\Services\PublicSite\SectionTextSearch;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

class PageBrowseController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    // An unknown page type never gets here: route model binding answers
    // 404 first.
    public function __invoke(Request $request, ?PageType $pageType = null): Response
    {
        $filters = BrowseFilters::fromQuery($request, $pageType);
        // The device picked in the search dialog. An unknown value is
        // ignored, so the cards fall back to their default device.
        $device = Device::tryFrom(is_string($request->query('device')) ? $request->query('device') : '');

        /** @var LengthAwarePaginator<int, Page> $paginator */
        $paginator = $filters->apply($filters->baseQuery())
            ->with(['website.industry', 'pageType'])
            ->orderByDesc('pages.published_at')
            ->orderByDesc('pages.id')
            ->paginate((int) config('uigarage.public.per_page'))
            ->withQueryString();

        // With ?q=, each card opens on the first section that says it.
        $matches = $filters->search !== null
            ? SectionTextSearch::firstMatches($paginator->getCollection()->modelKeys(), $filters->search)
            : [];

        return Inertia::render('pages/index', [
            'pages' => [
                'items' => $paginator->getCollection()->map(fn (Page $page) => PageCardPresenter::present($page, $device, $matches[$page->id] ?? null))->values()->all(),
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
            'device' => $device?->value,
            'seo' => $this->seo($pageType, $filters, $paginator),
        ]);
    }

    // ──────────────────────────────────────────────
    // 2. seo()
    // ──────────────────────────────────────────────
    // Thin lists and any filtered view are noindex, so search engines
    // only see lists worth landing on. Page 2+ keeps its page number in
    // the canonical URL.
    /**
     * @param  LengthAwarePaginator<int, Page>  $paginator
     * @return array<string, mixed>
     */
    private function seo(?PageType $type, BrowseFilters $filters, LengthAwarePaginator $paginator): array
    {
        $base = $type ? route('pages.type', ['pageType' => $type->slug]) : route('pages.index');

        return [
            'title' => $type ? "{$type->name} pages from real websites" : 'Website pages from real websites',
            'description' => $type
                ? "Browse real {$type->name} pages, captured from live websites with every section outlined and tagged."
                : 'Browse real website pages, captured from live sites with every section outlined and tagged by industry, style and color.',
            'canonical' => $paginator->currentPage() > 1 ? "{$base}?page={$paginator->currentPage()}" : $base,
            'noindex' => $filters->isFiltered() || $paginator->total() < (int) config('uigarage.public.index_threshold'),
            'image' => null,
            'breadcrumbs' => [
                ['label' => 'Home', 'href' => route('home')],
                ['label' => 'Pages', 'href' => $type ? route('pages.index') : null],
                ...($type ? [['label' => $type->name, 'href' => null]] : []),
            ],
        ];
    }
}
