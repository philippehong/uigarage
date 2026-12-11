<?php

/**
 * HomeController
 *
 * The home page: the newest published websites as cards, each with its
 * icon and the cover of its first page, and a way into the browse list
 * (spec 004; spec 002 showed pages here).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke() - newest site cards, totals, seo
 * 2. covers()   - the first public page of each site, home first
 * ---------------------------------------------------------
 *
 * @see resources/js/pages/home.tsx - the page
 */

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Http\Presenters\WebsiteCardPresenter;
use App\Models\Page;
use App\Models\Website;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    // Only websites with at least one public page are listed, so a card
    // never leads to a 404. Newest first by the day they were published.
    public function __invoke(): Response
    {
        // Untyped on purpose: whereHas hands in a relation query, and the
        // local scope is resolved by Eloquent at runtime.
        $visible = fn ($pages) => $pages->publiclyVisible();
        $query = Website::query()->published()->whereHas('pages', $visible);

        $websites = (clone $query)
            ->with('industry')
            ->withCount(['pages as public_pages_count' => $visible])
            ->latest('published_at')
            ->latest('id')
            ->limit(12)
            ->get();
        $covers = $this->covers($websites);

        return Inertia::render('home', [
            'sites' => $websites->map(fn (Website $website) => WebsiteCardPresenter::present($website, $covers->get($website->id)))->values()->all(),
            'total' => $query->count(),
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

    // ──────────────────────────────────────────────
    // 2. covers()
    // ──────────────────────────────────────────────
    // One query for all twelve sites, then the first page of each in the
    // same order as the website page (page type order, then path).
    /**
     * @param  EloquentCollection<int, Website>  $websites
     * @return Collection<int, Page>
     */
    private function covers(EloquentCollection $websites): Collection
    {
        return Page::query()
            ->publiclyVisible()
            ->whereIn('pages.website_id', $websites->modelKeys())
            ->with('pageType')
            ->get()
            ->groupBy('website_id')
            ->map(fn (Collection $pages) => $pages
                ->sortBy(fn (Page $page) => [$page->pageType->position ?? PHP_INT_MAX, $page->path])
                ->first());
    }
}
