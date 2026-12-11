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
use App\Models\Website;
use App\Support\PageTitles;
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
    public function __invoke(Website $website, Page $page): Response
    {
        abort_unless(Page::query()->publiclyVisible()->whereKey($page->id)->exists(), 404);

        $page->setRelation('website', $website);

        return Inertia::render('sites/page', [
            'page' => PageDetailPresenter::present($page),
            'seo' => $this->seo($page),
        ]);
    }

    // ──────────────────────────────────────────────
    // 2. seo()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    private function seo(Page $page): array
    {
        $label = PageCardPresenter::label($page);
        $visible = $page->visibleSections();
        $sections = $visible->map(fn ($section) => Str::lower($section->sectionType->name))->unique()->take(4)->implode(', ');

        return [
            // "GitHub pricing page design: 8 sections" (PageTitles).
            'title' => app(PageTitles::class)->seoTitle($page, $visible->count()),
            'description' => Str::limit($page->description ?: "The {$label}, captured from the live site and split into sections".($sections !== '' ? ": {$sections}." : '.'), 155),
            'canonical' => PageCardPresenter::url($page),
            'noindex' => false,
            'image' => PageCardPresenter::card($page)['src'] ?? null,
            'breadcrumbs' => [
                ['label' => 'Home', 'href' => route('home')],
                ['label' => 'Pages', 'href' => route('pages.index')],
                ['label' => $page->website->name, 'href' => route('sites.show', ['website' => $page->website->slug])],
                // "Features" or, for a second features page, "Features: Copilot".
                ['label' => ($page->pageType->name ?? $page->slug).(($suffix = app(PageTitles::class)->suffix($page)) !== null ? ": {$suffix}" : ''), 'href' => null],
            ],
        ];
    }
}
