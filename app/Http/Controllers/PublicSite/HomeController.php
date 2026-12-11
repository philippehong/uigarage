<?php

/**
 * HomeController
 *
 * The home page: the newest published websites as cards and a way into
 * the browse list. Philippe asked for sites here, not pages (2026-12-11).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke() - newest site cards, totals, seo
 * ---------------------------------------------------------
 *
 * @see resources/js/pages/home.tsx - the page
 */

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Http\Presenters\SiteCardPresenter;
use App\Models\Page;
use App\Models\Website;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    // A website shows once it has at least one public page. Its public
    // pages are loaded with it, to count them and pick the cover card.
    public function __invoke(): Response
    {
        $visiblePages = fn ($query) => $query->publiclyVisible();

        $websites = Website::query()
            ->published()
            ->whereHas('pages', $visiblePages)
            ->with(['industry', 'pages' => fn ($query) => $query->publiclyVisible()->with('pageType')])
            ->latest('published_at')
            ->latest('id')
            ->limit(12)
            ->get();

        return Inertia::render('home', [
            'sites' => $websites->map(fn (Website $website) => SiteCardPresenter::present($website, $website->pages))->values()->all(),
            'total' => Website::query()->published()->whereHas('pages', $visiblePages)->count(),
            'pageTotal' => Page::query()->publiclyVisible()->count(),
            'seo' => [
                'title' => 'UI Garage: real website pages, split into sections',
                'description' => 'Browse real website pages with every section outlined and tagged. Copy any section to your AI tool as an image and structured details.',
                'canonical' => route('home'),
                'noindex' => false,
                'image' => null,
                'breadcrumbs' => [],
            ],
        ]);
    }
}
