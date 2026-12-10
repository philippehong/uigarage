<?php

/**
 * HomeController
 *
 * The home page: the newest published pages as cards and a way into the
 * browse list (spec 002, FR-001).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke() - newest page cards, totals, seo
 * ---------------------------------------------------------
 *
 * @see resources/js/pages/home.tsx - the page
 */

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Http\Presenters\PageCardPresenter;
use App\Models\Page;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    public function __invoke(): Response
    {
        $pages = Page::query()
            ->publiclyVisible()
            ->with(['website.industry', 'pageType'])
            ->latest('published_at')
            ->latest('id')
            ->limit(12)
            ->get();

        return Inertia::render('home', [
            'pages' => $pages->map(fn (Page $page) => PageCardPresenter::present($page))->values()->all(),
            'total' => Page::query()->publiclyVisible()->count(),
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
