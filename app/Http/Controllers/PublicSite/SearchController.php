<?php

/**
 * SearchController
 *
 * JSON for the global search dialog (spec 005). The dialog calls these as
 * the person types; picking "Show results" then visits /pages with the
 * same filters, which renders on the server as before.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. suggest() - grouped suggestions, or the browse view when empty
 * 2. preview() - the result count and the first three page cards
 * ---------------------------------------------------------
 *
 * @see App\Services\PublicSite\SearchSuggestions
 * @see App\Services\PublicSite\BrowseFilters
 * @see resources/js/components/public/global-search/search-dialog.tsx
 */

namespace App\Http\Controllers\PublicSite;

use App\Enums\Device;
use App\Http\Controllers\Controller;
use App\Http\Presenters\PageCardPresenter;
use App\Http\Requests\PublicSite\SearchRequest;
use App\Models\Page;
use App\Services\PublicSite\BrowseFilters;
use App\Services\PublicSite\MatchingSections;
use App\Services\PublicSite\SearchSuggestions;
use Illuminate\Http\JsonResponse;

class SearchController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. suggest()
    // ──────────────────────────────────────────────
    // Nothing typed and no type picked in the rail: the browse view.
    // Otherwise the grouped list, each count already narrowed by the
    // filters the person picked.
    public function suggest(SearchRequest $request): JsonResponse
    {
        $filters = BrowseFilters::fromQuery($request);
        $suggestions = new SearchSuggestions($filters);
        $term = trim((string) $request->validated('term', ''));
        $scope = $request->validated('scope');

        if ($term === '' && $scope === null) {
            return response()->json(['groups' => [], 'browse' => $suggestions->browse()]);
        }

        return response()->json(['groups' => $suggestions->suggest($term, $scope), 'browse' => null]);
    }

    // ──────────────────────────────────────────────
    // 2. preview()
    // ──────────────────────────────────────────────
    // Feeds the right-hand preview and the "Show N pages" button. Newest
    // first, like /pages, so the preview matches the list it leads to.
    public function preview(SearchRequest $request): JsonResponse
    {
        $filters = BrowseFilters::fromQuery($request);
        $device = Device::tryFrom((string) $request->validated('device', ''));
        $query = $filters->apply($filters->baseQuery());

        $total = (clone $query)->count();
        $pages = $query->with(['website.industry', 'pageType'])
            ->orderByDesc('pages.published_at')
            ->orderByDesc('pages.id')
            ->limit(3)
            ->get();

        // A section filter opens each card on the section that matched.
        $matches = MatchingSections::forPages($pages->modelKeys(), $filters);
        $linkQuery = MatchingSections::linkQuery($filters, $device);

        return response()->json([
            'total' => $total,
            'items' => $pages->map(fn (Page $page) => PageCardPresenter::present($page, $device, $matches[$page->id] ?? null, $linkQuery))->values()->all(),
        ]);
    }
}
