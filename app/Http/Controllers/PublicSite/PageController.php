<?php

/**
 * PageController
 *
 * One public page at /sites/{website}/{page}: the full captured page with
 * its sections outlined and Copy to AI (spec 002, US2 and US3). Only a
 * publicly visible page answers. Everything else is a 404, so unreviewed
 * work never leaks.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke() - check visibility, render
 * 2. seo()      - title, description, canonical, image, breadcrumbs
 * ---------------------------------------------------------
 *
 * @see App\Http\Presenters\PageDetailPresenter - page payload
 * @see resources/js/pages/sites/page.tsx       - the page
 */

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Http\Presenters\PageCardPresenter;
use App\Http\Presenters\PageDetailPresenter;
use App\Models\Page;
use App\Models\User;
use App\Models\Website;
use App\Services\Saves\SavedState;
use App\Support\PageTitle;
use App\Support\StyleGuideLink;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PageController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    // Scoped bindings already make sure the page belongs to the website.
    // The visibility check reuses the same scope as every list.
    public function __invoke(Request $request, Website $website, Page $page): Response
    {
        abort_unless(Page::query()->publiclyVisible()->whereKey($page->id)->exists(), 404);

        $page->setRelation('website', $website);

        return Inertia::render('sites/page', [
            'page' => PageDetailPresenter::present($page, $request->user()),
            'seo' => $this->seo($page),
            // Shown only with a built guide and the flag on (spec 006).
            'style_guide_href' => StyleGuideLink::for($website, $request->user()),
            // Save buttons (spec 009, US3). Null when saves are off.
            'saves' => SavedState::forPage($page, $request->user() instanceof User ? $request->user() : null),
        ]);
    }

    // ──────────────────────────────────────────────
    // 2. seo()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    private function seo(Page $page): array
    {
        return [
            // "GitHub Pricing page design"; the layout adds " - UI Garage".
            'title' => PageTitle::seo($page),
            'description' => Str::limit(PageDetailPresenter::summary($page), 160),
            'canonical' => PageCardPresenter::url($page),
            'noindex' => false,
            'image' => PageCardPresenter::card($page)['src'] ?? null,
            'breadcrumbs' => [
                ['label' => 'Home', 'href' => route('home')],
                ['label' => 'Pages', 'href' => route('pages.index')],
                ['label' => $page->website->name, 'href' => route('sites.show', ['website' => $page->website->slug])],
                ['label' => PageTitle::pageName((string) $page->path, $page->pageType?->name, $page->website->name), 'href' => null],
            ],
        ];
    }
}
