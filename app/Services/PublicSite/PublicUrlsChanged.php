<?php

/**
 * PublicUrlsChanged
 *
 * Called when a page goes live, leaves the site or is deleted. It clears
 * the cached sitemap and tells search engines through IndexNow (spec 011,
 * US4, FR-019), so new pages are found in minutes.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. forPage() - the page, its website and its list URLs
 * 2. notify()  - clear the sitemap cache, queue the ping
 * ---------------------------------------------------------
 *
 * @see App\Jobs\PingIndexNowJob
 * @see App\Http\Controllers\PublicSite\SitemapController - the cache key
 */

namespace App\Services\PublicSite;

use App\Http\Presenters\PageCardPresenter;
use App\Jobs\PingIndexNowJob;
use App\Models\Page;
use Illuminate\Support\Facades\Cache;

class PublicUrlsChanged
{
    // ──────────────────────────────────────────────
    // 1. forPage()
    // ──────────────────────────────────────────────
    // Call it before a delete: the URL is built from the page's slugs.
    // The website page and its page type list change with the page too.
    public function forPage(Page $page): void
    {
        $page->loadMissing(['website', 'pageType']);

        $urls = [PageCardPresenter::url($page), route('sites.show', $page->website)];
        if ($page->pageType !== null) {
            $urls[] = route('pages.type', $page->pageType);
        }

        $this->notify($urls);
    }

    // ──────────────────────────────────────────────
    // 2. notify()
    // ──────────────────────────────────────────────
    /** @param  list<string>  $urls */
    public function notify(array $urls): void
    {
        Cache::forget('sitemap.xml');
        Cache::forget('llms.txt');

        if ((string) config('uigarage.indexnow.key') !== '') {
            PingIndexNowJob::dispatch(array_values(array_unique($urls)));
        }
    }
}
