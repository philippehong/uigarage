<?php

/**
 * LandingPageController
 *
 * Industry and style landing pages for search: /industries/{industry} and
 * /styles/{style} (spec 011, US4, FR-018). Same grid and filters as
 * /pages, with the term pinned and its own title, intro and noindex rule.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. industry() / style() - pin the term, 404 when it has no page
 * 2. seo()                - title, intro, canonical, noindex, breadcrumbs
 * ---------------------------------------------------------
 *
 * @see App\Http\Controllers\PublicSite\PageBrowseController::render()
 * @see App\Services\PublicSite\BrowseFilters::pin()
 */

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Models\Industry;
use App\Models\Page;
use App\Models\Style;
use App\Services\PublicSite\BrowseFilters;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Response;

class LandingPageController extends Controller
{
    public function __construct(private readonly PageBrowseController $browse) {}

    // ──────────────────────────────────────────────
    // 1. industry() / style()
    // ──────────────────────────────────────────────
    // An industry or style with no published page is a 404, never an
    // empty page that search engines would call thin.
    public function industry(Request $request, Industry $industry): Response
    {
        return $this->show($request, $industry);
    }

    public function style(Request $request, Style $style): Response
    {
        return $this->show($request, $style);
    }

    private function show(Request $request, Industry|Style $term): Response
    {
        $filters = BrowseFilters::fromQuery($request)->pin($term);
        abort_unless($filters->apply($filters->baseQuery())->exists(), 404);

        return $this->browse->render($request, $filters, fn (LengthAwarePaginator $paginator) => $this->seo($term, $filters, $paginator));
    }

    // ──────────────────────────────────────────────
    // 2. seo()
    // ──────────────────────────────────────────────
    // Indexable from 3 pages (landing_index_threshold): a niche industry
    // is still worth a landing page. Query filters on top make it
    // noindex, with the canonical pointing back to the plain page.
    /**
     * @param  LengthAwarePaginator<int, Page>  $paginator
     * @return array<string, mixed>
     */
    private function seo(Industry|Style $term, BrowseFilters $filters, LengthAwarePaginator $paginator): array
    {
        $isIndustry = $term instanceof Industry;
        $base = $isIndustry ? route('industries.show', ['industry' => $term->slug]) : route('styles.show', ['style' => $term->slug]);
        $title = "{$term->name} website design examples";
        $count = $paginator->total();
        $description = $isIndustry
            ? "Real {$term->name} websites: {$count} pages captured from live sites, with every section outlined, measured and free to copy as a prompt."
            : "Real websites with a {$term->name} style: {$count} pages captured from live sites, with every section outlined, measured and free to copy as a prompt.";

        return [
            'title' => $title,
            'description' => $description,
            'canonical' => $paginator->currentPage() > 1 ? "{$base}?page={$paginator->currentPage()}" : $base,
            'noindex' => $filters->isFiltered() || $count < (int) config('uigarage.public.landing_index_threshold'),
            'image' => null,
            'heading' => $title,
            'lede' => $description,
            'breadcrumbs' => [
                ['label' => 'Home', 'href' => route('home')],
                ['label' => 'Pages', 'href' => route('pages.index')],
                ['label' => $term->name, 'href' => null],
            ],
        ];
    }
}
