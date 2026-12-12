<?php

/**
 * PageMarkdownController
 *
 * Serves the Markdown twin of a public page at
 * /sites/{website}/{page}.md (spec 011, US5, FR-022). The Link header
 * names the HTML page as canonical, so search engines never rank the
 * twin instead of the page.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke() - 404 unless public, then text/markdown
 * ---------------------------------------------------------
 *
 * @see App\Services\AiSearch\PageMarkdown
 */

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Http\Presenters\PageCardPresenter;
use App\Models\Page;
use App\Models\Website;
use App\Services\AiSearch\PageMarkdown;
use Illuminate\Http\Response;

class PageMarkdownController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    public function __invoke(Website $website, Page $page, PageMarkdown $markdown): Response
    {
        abort_unless(Page::query()->publiclyVisible()->whereKey($page->id)->exists(), 404);

        $page->setRelation('website', $website);

        return response($markdown->build($page), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Link' => '<'.PageCardPresenter::url($page).'>; rel="canonical"',
        ]);
    }
}
