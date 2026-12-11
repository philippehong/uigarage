<?php

/**
 * WebsiteController
 *
 * One public website at /sites/{website}: its details and its published
 * pages as cards (spec 002, US1b), grouped into categories such as
 * Landing pages, Pricing and Blog. Unpublished websites answer 404.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke()   - check visibility, list pages, render
 * 2. categories() - the categories this website has pages in, in order
 * ---------------------------------------------------------
 *
 * @see resources/js/pages/sites/show.tsx - the page
 */

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Http\Presenters\PageCardPresenter;
use App\Models\Page;
use App\Models\Style;
use App\Models\Website;
use App\Support\PageCategories;
use App\Support\StyleGuideLink;
use App\Support\Summaries;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class WebsiteController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    // A website with no publicly visible page is a 404 too, so a website
    // whose only page was unpublished never shows an empty shell.
    public function __invoke(Request $request, Website $website): Response
    {
        $pages = Page::query()
            ->publiclyVisible()
            ->where('pages.website_id', $website->id)
            ->with(['pageType', 'website.industry'])
            ->get()
            // Category order first, so cards come out in the same order as
            // the category headings, then page type order, then path.
            ->sortBy(fn (Page $page) => [
                array_search(PageCategories::of($page->pageType?->slug), array_keys(PageCategories::CATEGORIES), true),
                $page->pageType->position ?? PHP_INT_MAX,
                $page->path,
            ])
            ->values();

        abort_if($website->published_at === null || $pages->isEmpty(), 404);

        $website->loadMissing(['industry', 'styles']);
        // The TLDR under the heading and in the meta description (SEO).
        $summary = Summaries::website($website, $pages);

        return Inertia::render('sites/show', [
            'website' => [
                'name' => $website->name,
                'domain' => $website->domain,
                'icon' => PageCardPresenter::icon($website),
                'description' => $summary,
                'industry' => $website->industry ? [
                    'name' => $website->industry->name,
                    'href' => route('pages.index', ['industry' => $website->industry->slug]),
                ] : null,
                'styles' => $website->styles->map(fn (Style $style) => [
                    'name' => $style->name,
                    'href' => route('pages.index', ['style' => $style->slug]),
                ])->values()->all(),
            ],
            // Each card also says its category, so the page can filter
            // without another request.
            'pages' => $pages->map(fn (Page $page) => [
                ...PageCardPresenter::present($page),
                'category' => PageCategories::of($page->pageType?->slug),
            ])->all(),
            'categories' => $this->categories($pages),
            // Shown only with a built guide and the flag on (spec 006).
            'style_guide_href' => StyleGuideLink::for($website, $request->user()),
            'seo' => [
                'title' => "{$website->name} website pages",
                'description' => Str::limit($summary, 160),
                'canonical' => route('sites.show', ['website' => $website->slug]),
                'noindex' => false,
                'image' => PageCardPresenter::card($pages->first())['src'] ?? null,
                'breadcrumbs' => [
                    ['label' => 'Home', 'href' => route('home')],
                    ['label' => 'Pages', 'href' => route('pages.index')],
                    ['label' => $website->name, 'href' => null],
                ],
            ],
        ]);
    }

    // ──────────────────────────────────────────────
    // 2. categories()
    // ──────────────────────────────────────────────
    // Only categories with at least one page, in the fixed order from
    // PageCategories, each with its page count for the filter pills.
    /**
     * @param  Collection<int, Page>  $pages
     * @return list<array{slug: string, name: string, count: int}>
     */
    private function categories(Collection $pages): array
    {
        $counts = $pages->countBy(fn (Page $page) => PageCategories::of($page->pageType?->slug));
        $categories = [];

        foreach (array_keys(PageCategories::CATEGORIES) as $slug) {
            if ($counts->has($slug)) {
                $categories[] = ['slug' => $slug, 'name' => PageCategories::name($slug), 'count' => (int) $counts->get($slug)];
            }
        }

        return $categories;
    }
}
