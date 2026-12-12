<?php

/**
 * PageController
 *
 * One public page at /sites/{website}/{page}: the full captured page with
 * its sections outlined and Copy prompt (spec 002, US2 and US3). Only a
 * publicly visible page answers. Everything else is a 404, so unreviewed
 * work never leaks.
 *
 * Arriving from a filtered list (?q=pricing, ?section=, ?color=,
 * ?keyword=), the page also gets `matches`: every section that matched,
 * so the page view can mark them and step through them, and a link back
 * to the results. ?device= opens the page on the device the list showed.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke() - check visibility, render
 * 2. matches()  - the sections the list's filters point at
 * 3. backUrl()  - the results the person came from
 * 4. seo()      - title, description, canonical, image, breadcrumbs
 * 4b. seoImages() - section screenshots for JSON-LD
 * ---------------------------------------------------------
 *
 * @see App\Http\Presenters\PageDetailPresenter - page payload
 * @see App\Services\PublicSite\MatchingSections - which sections matched
 * @see resources/js/pages/sites/page.tsx       - the page
 */

namespace App\Http\Controllers\PublicSite;

use App\Enums\Device;
use App\Http\Controllers\Controller;
use App\Http\Presenters\PageCardPresenter;
use App\Http\Presenters\PageDetailPresenter;
use App\Http\Presenters\PublicImage;
use App\Models\Page;
use App\Models\User;
use App\Models\Website;
use App\Services\PublicSite\BrowseFilters;
use App\Services\PublicSite\MatchingSections;
use App\Services\Saves\SavedState;
use App\Support\AltText;
use App\Support\PageTitle;
use App\Support\StyleGuideLink;
use App\Support\StyleGuidePreview;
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
            // Swatches, fonts and the Pro DESIGN.md link for the action box.
            'style_guide' => StyleGuidePreview::for($website, $request->user() instanceof User ? $request->user() : null),
            // Save buttons (spec 009, US3). Null when saves are off.
            'saves' => SavedState::forPage($page, $request->user() instanceof User ? $request->user() : null),
            'matches' => $this->matches($request, $page),
            // The device the list showed. Unknown values are ignored.
            'device' => Device::tryFrom(is_string($request->query('device')) ? $request->query('device') : '')?->value,
        ]);
    }

    // ──────────────────────────────────────────────
    // 2. matches()
    // ──────────────────────────────────────────────
    // Null without a section filter, so a plain visit looks as it always
    // did. With one, the list of sections may still be empty (a page
    // found by its title): the strip then says so instead of vanishing.
    /** @return array{label: string, sections: list<array{slug: string, snippet: string|null}>, back: string}|null */
    private function matches(Request $request, Page $page): ?array
    {
        $filters = BrowseFilters::fromQuery($request);

        if (! MatchingSections::applies($filters)) {
            return null;
        }

        return [
            'label' => MatchingSections::label($filters),
            'sections' => MatchingSections::forPage($page, $filters),
            'back' => $this->backUrl($request, $filters),
        ];
    }

    // ──────────────────────────────────────────────
    // 3. backUrl()
    // ──────────────────────────────────────────────
    // The list the person came from, with all its filters and its page
    // number, when the browser says so. Only our own /pages lists count,
    // so the link never sends anyone to another site.
    private function backUrl(Request $request, BrowseFilters $filters): string
    {
        $referer = (string) $request->headers->get('referer', '');
        $from = parse_url($referer);
        $ours = parse_url(url('/'));

        if (($from['host'] ?? null) === ($ours['host'] ?? null) && str_starts_with($from['path'] ?? '', '/pages')) {
            return $referer;
        }

        $device = Device::tryFrom(is_string($request->query('device')) ? $request->query('device') : '');
        $query = MatchingSections::linkQuery($filters, $device);

        return route('pages.index').($query !== '' ? "?{$query}" : '');
    }

    // ──────────────────────────────────────────────
    // 4. seo()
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
            // Section screenshots as JSON-LD ImageObjects (spec 011, US4),
            // so image search can show and credit each section.
            'images' => $this->seoImages($page),
            // The Markdown twin, so agents find it from the HTML (spec 011).
            'markdown' => route('sites.page.markdown', ['website' => $page->website->slug, 'page' => $page->slug]),
        ];
    }

    // ──────────────────────────────────────────────
    // 4b. seoImages()
    // ──────────────────────────────────────────────
    // Desktop crops in page order, with the same alt text the page uses.
    // Capped, because a long page would bloat the head for little gain.
    /** @return list<array{url: string, caption: string}> */
    private function seoImages(Page $page): array
    {
        $images = [];

        foreach ($page->visibleSections()->take(12) as $section) {
            $device = $section->devices()[0] ?? null;
            $image = $device ? PublicImage::section($section, $device, 'large') : null;

            if ($image !== null) {
                $images[] = ['url' => $image['src'], 'caption' => AltText::section($section, $page->website)];
            }
        }

        return $images;
    }
}
