<?php

/**
 * SectionTypeController
 *
 * The Sections list (spec 011, US7, rebuilt 2026-12-12 to match Pages and
 * Sites): /sections lists every public section as a card, with the same
 * filter bar, device switch, word search and pagination as /pages.
 * /sections/{type} is the same list with one section type picked from
 * the path ("pricing table examples"), a real landing page for search.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. index()     - every section type
 *    show()      - one type, pinned from the path
 *    render()    - filter, paginate, render
 *    hasPublicSection() - the 404 check
 * 3. card()      - one section as a card
 * 4. seo()       - title, intro, canonical, noindex, breadcrumbs
 * ---------------------------------------------------------
 *
 * @see App\Services\PublicSite\SectionBrowse  - the section filters and counts
 * @see resources/js/pages/sections/index.tsx  - the page
 * @see App\Http\Presenters\SectionCopyPayload - the Copy prompt data
 */

namespace App\Http\Controllers\PublicSite;

use App\Enums\Device;
use App\Http\Controllers\Controller;
use App\Http\Presenters\PageCardPresenter;
use App\Http\Presenters\PublicImage;
use App\Http\Presenters\SectionCopyPayload;
use App\Http\Presenters\SectionWindow;
use App\Models\Section;
use App\Models\SectionType;
use App\Services\PublicSite\BrowseFilters;
use App\Services\PublicSite\SectionBrowse;
use App\Support\AltText;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

class SectionTypeController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. index() and show()
    // ──────────────────────────────────────────────
    public function index(Request $request): Response
    {
        return $this->render($request, null);
    }

    // A type with no public section at all is a 404, never a thin empty
    // landing page. Filters that leave nothing show the empty state.
    public function show(Request $request, SectionType $sectionType): Response
    {
        abort_unless($this->hasPublicSection($sectionType), 404);

        return $this->render($request, $sectionType);
    }

    // Desktop first. ?device=tablet|mobile shows those crops instead, so
    // only sections captured on that device are listed.
    private function render(Request $request, ?SectionType $pathType): Response
    {
        $device = Device::tryFrom(is_string($request->query('device')) ? $request->query('device') : '');
        $filters = BrowseFilters::fromQuery($request);
        if ($pathType) {
            $filters->pin($pathType);
        }
        $browse = new SectionBrowse($filters, $device ?? Device::Desktop);

        /** @var LengthAwarePaginator<int, Section> $paginator */
        $paginator = $browse->query()
            ->with(['page.website', 'page.pageType', 'sectionType'])
            ->orderByDesc('sections.published_at')
            ->orderByDesc('sections.id')
            ->paginate((int) config('uigarage.public.per_page'))
            ->withQueryString();

        return Inertia::render('sections/index', [
            'sections' => [
                'items' => $paginator->getCollection()->map(fn (Section $section) => $this->card($section, $browse->device))->values()->all(),
                'total' => $paginator->total(),
                'currentPage' => $paginator->currentPage(),
                'lastPage' => $paginator->lastPage(),
                'prevUrl' => $paginator->previousPageUrl(),
                'nextUrl' => $paginator->nextPageUrl(),
            ],
            'filters' => [
                'active' => $filters->active(),
                'options' => $browse->options(),
                'types' => $browse->typeOptions(),
            ],
            'search' => $filters->search,
            'device' => $device?->value,
            'seo' => $this->seo($filters, $pathType, $device, $paginator),
        ]);
    }

    // Any device counts, so a type captured only on phones still has a page.
    private function hasPublicSection(SectionType $type): bool
    {
        return Section::query()
            ->publiclyVisible()
            ->where('section_type_id', $type->id)
            ->whereHas('page', fn ($pages) => $pages->publiclyVisible())
            ->exists();
    }

    // ──────────────────────────────────────────────
    // 3. card()
    // ──────────────────────────────────────────────
    // The card links to the section inside its page (#slug), where the
    // rest of the page gives it context. `preview` is the window onto the
    // full page that the card shows; `image` is the section crop, kept
    // for Copy prompt and as a fallback.
    /** @return array<string, mixed> */
    private function card(Section $section, Device $device): array
    {
        $page = $section->page;
        $params = ['section' => $section->id, 'device' => $device->value];

        return [
            'id' => $section->id,
            'title' => $section->title ?: $section->sectionType->name,
            'alt' => AltText::section($section, $page->website),
            'href' => PageCardPresenter::url($page).'#'.$section->slug,
            'page' => PageCardPresenter::label($page),
            'website' => PageCardPresenter::website($page->website),
            'image' => PublicImage::section($section, $device, 'large'),
            'preview' => SectionWindow::present($section, $device),
            'copy' => SectionCopyPayload::build($section, $device),
            'copy_image' => route('downloads.section-clean', $params, false),
        ];
    }

    // ──────────────────────────────────────────────
    // 4. seo()
    // ──────────────────────────────────────────────
    // Same rules as /pages: any query filter, a device view or a thin
    // list is noindex. A type page is indexable from 3 sections
    // (landing_index_threshold), the full list from index_threshold.
    /**
     * @param  LengthAwarePaginator<int, Section>  $paginator
     * @return array<string, mixed>
     */
    private function seo(BrowseFilters $filters, ?SectionType $type, ?Device $device, LengthAwarePaginator $paginator): array
    {
        $base = $type ? route('sections.show', ['sectionType' => $type->slug]) : route('sections.index');
        $threshold = (int) config($type ? 'uigarage.public.landing_index_threshold' : 'uigarage.public.index_threshold');
        $total = $paginator->total();

        $title = $type ? "{$type->name} examples from real websites" : 'Website section examples from real sites';
        $description = $type
            ? "{$total} real {$type->name} sections from live websites. See how top sites design it, then download it or copy it as a prompt for Claude, ChatGPT or Cursor."
            : 'Real website sections from live sites: heroes, pricing tables, footers and more. Filter by type, industry, style and color, then copy any section as a prompt.';

        $crumbs = [
            ['label' => 'Home', 'href' => route('home')],
            ['label' => 'Sections', 'href' => $type ? route('sections.index') : null],
        ];
        if ($type) {
            $crumbs[] = ['label' => $type->name, 'href' => null];
        }

        return [
            'title' => $title,
            'description' => $description,
            'canonical' => $paginator->currentPage() > 1 ? "{$base}?page={$paginator->currentPage()}" : $base,
            'noindex' => $filters->isFiltered() || ($device !== null && $device !== Device::Desktop) || $total < $threshold,
            'image' => null,
            'heading' => $type ? $title : null,
            'lede' => $type ? $description : null,
            'breadcrumbs' => $crumbs,
        ];
    }
}
