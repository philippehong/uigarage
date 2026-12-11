<?php

/**
 * PageTitles
 *
 * Builds the title UI Garage shows for a page: "GitHub pricing page".
 * The site's own <title> ("GitHub Features · GitHub") is kept in the
 * database for search and Copy to AI, but never shown as the heading,
 * because every site writes it differently.
 *
 * When two public pages of one website share a page type, the extra ones
 * get the last part of their path: "GitHub features page: Copilot".
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. heading()   - "GitHub features page: Copilot"
 * 2. seoTitle()  - "GitHub pricing page design: 8 sections"
 * 3. suffix()    - the path part that tells same-type pages apart
 * 4. shared()    - the same-type pages of a website, one query per site
 * 5. warm()      - load many websites at once for a list of cards
 * ---------------------------------------------------------
 *
 * Bound as a scoped singleton, so the per-website lookups live for one
 * request or job only.
 *
 * @see App\Http\Presenters\PageCardPresenter   - cards and alt text
 * @see App\Http\Presenters\PageDetailPresenter - page header, prev/next
 */

namespace App\Support;

use App\Models\Page;
use Illuminate\Support\Str;

class PageTitles
{
    /**
     * Public pages per website, grouped by page type id:
     * [website_id => [page_type_id => [page_id => path]]].
     *
     * @var array<int, array<int, array<int, string>>>
     */
    private array $byWebsite = [];

    // ──────────────────────────────────────────────
    // 1. heading()
    // ──────────────────────────────────────────────
    // Expects page.website and page.pageType loaded. A page with no type
    // yet is just "GitHub page".
    public function heading(Page $page): string
    {
        $type = $page->pageType ? Str::lower($page->pageType->name).' ' : '';
        $suffix = $this->suffix($page);

        return "{$page->website->name} {$type}page".($suffix !== null ? ": {$suffix}" : '');
    }

    // ──────────────────────────────────────────────
    // 2. seoTitle()
    // ──────────────────────────────────────────────
    // The browser tab and Google result. The app adds "- UI Garage".
    // "design" and the section count match what people search for.
    public function seoTitle(Page $page, int $sectionCount): string
    {
        $count = $sectionCount === 1 ? '1 section' : "{$sectionCount} sections";

        return Str::ucfirst($this->heading($page))." design: {$count}";
    }

    // ──────────────────────────────────────────────
    // 3. suffix()
    // ──────────────────────────────────────────────
    // Among pages of the same type, the one with the shortest path keeps
    // the plain title (/features stays "GitHub features page"). Every
    // other one gets its last path part (/features/copilot: "Copilot").
    // When two share the shortest length, all of them get a suffix.
    public function suffix(Page $page): ?string
    {
        if ($page->page_type_id === null) {
            return null;
        }

        $paths = $this->shared($page)[$page->page_type_id] ?? [];
        $paths[$page->id] = $page->path ?: '/';

        if (count($paths) < 2) {
            return null;
        }

        $depth = fn (string $path): int => count(array_filter(explode('/', $path)));
        $shortest = min(array_map($depth, $paths));
        $atShortest = array_filter($paths, fn (string $path) => $depth($path) === $shortest);

        if (count($atShortest) === 1 && array_key_first($atShortest) === $page->id) {
            return null;
        }

        $segments = array_values(array_filter(explode('/', (string) parse_url($paths[$page->id], PHP_URL_PATH))));
        $last = end($segments);

        // The home page has no path part to show.
        if ($last === false) {
            return null;
        }

        // "/blog/what-is-copilot.html" reads "What Is Copilot".
        return Str::headline(pathinfo(urldecode($last), PATHINFO_FILENAME));
    }

    // ──────────────────────────────────────────────
    // 4. shared()
    // ──────────────────────────────────────────────
    /** @return array<int, array<int, string>> */
    private function shared(Page $page): array
    {
        if (! array_key_exists($page->website_id, $this->byWebsite)) {
            $this->warm([$page->website_id]);
        }

        return $this->byWebsite[$page->website_id] ?? [];
    }

    // ──────────────────────────────────────────────
    // 5. warm()
    // ──────────────────────────────────────────────
    // One query for every website on a list, instead of one per card.
    /** @param iterable<int> $websiteIds */
    public function warm(iterable $websiteIds): void
    {
        $missing = collect($websiteIds)->unique()->reject(fn (int $id) => array_key_exists($id, $this->byWebsite))->values();

        if ($missing->isEmpty()) {
            return;
        }

        foreach ($missing as $id) {
            $this->byWebsite[$id] = [];
        }

        Page::query()
            ->publiclyVisible()
            ->whereIn('pages.website_id', $missing)
            ->whereNotNull('pages.page_type_id')
            ->get(['pages.id', 'pages.website_id', 'pages.page_type_id', 'pages.path'])
            ->each(function (Page $row): void {
                $typeId = $row->page_type_id;

                if ($typeId !== null) {
                    $this->byWebsite[$row->website_id][$typeId][$row->id] = $row->path ?: '/';
                }
            });
    }
}
