<?php

/**
 * WebsiteController
 *
 * One public website at /sites/{website}: its details and its published
 * pages as cards (spec 002, US1b). Unpublished websites answer 404.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke() - check visibility, list pages, render
 * ---------------------------------------------------------
 *
 * @see resources/js/pages/sites/show.tsx - the page
 */

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Http\Presenters\PageCardPresenter;
use App\Http\Presenters\WebsiteCardPresenter;
use App\Models\Page;
use App\Models\Style;
use App\Models\Website;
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
    public function __invoke(Website $website): Response
    {
        $pages = Page::query()
            ->publiclyVisible()
            ->where('pages.website_id', $website->id)
            ->with(['pageType', 'website.industry'])
            ->get()
            ->sortBy(fn (Page $page) => [$page->pageType->position ?? PHP_INT_MAX, $page->path])
            ->values();

        abort_if($website->published_at === null || $pages->isEmpty(), 404);

        $website->loadMissing(['industry', 'styles']);

        return Inertia::render('sites/show', [
            'website' => [
                'name' => $website->name,
                'domain' => $website->domain,
                'url' => 'https://'.$website->domain,
                'icon' => WebsiteCardPresenter::icon($website),
                'description' => $website->description,
                'industry' => $website->industry ? [
                    'name' => $website->industry->name,
                    'href' => route('pages.index', ['industry' => $website->industry->slug]),
                ] : null,
                'styles' => $website->styles->map(fn (Style $style) => [
                    'name' => $style->name,
                    'href' => route('pages.index', ['style' => $style->slug]),
                ])->values()->all(),
            ],
            'pages' => $pages->map(fn (Page $page) => PageCardPresenter::present($page))->all(),
            'seo' => [
                'title' => "{$website->name} website pages",
                'description' => Str::limit($website->description ?: "Pages of {$website->name}, captured from the live site with every section outlined and tagged.", 155),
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
}
