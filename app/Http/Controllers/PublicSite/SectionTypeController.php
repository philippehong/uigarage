<?php

/**
 * SectionTypeController
 *
 * Section type pages for search (spec 011, US7): /sections lists every
 * section type with public examples, grouped, and /sections/{type} shows
 * real examples of one type ("pricing table examples"), 24 per page, with
 * a device switch and Copy prompt on every card.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. index()     - groups of types with a count and a preview image
 * 2. show()      - one type's sections, newest first, one device
 * 3. card()      - one section as a card
 * 4. seo()       - title, intro, canonical, noindex, breadcrumbs
 * 5. visible()   - public sections on public pages
 * ---------------------------------------------------------
 *
 * @see resources/js/pages/sections/index.tsx
 * @see resources/js/pages/sections/show.tsx
 * @see App\Http\Presenters\SectionCopyPayload - the Copy prompt data
 */

namespace App\Http\Controllers\PublicSite;

use App\Enums\Device;
use App\Http\Controllers\Controller;
use App\Http\Presenters\PageCardPresenter;
use App\Http\Presenters\PublicImage;
use App\Http\Presenters\SectionCopyPayload;
use App\Models\Section;
use App\Models\SectionType;
use App\Models\SectionTypeGroup;
use App\Support\AltText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

class SectionTypeController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. index()
    // ──────────────────────────────────────────────
    // A type with no public section is left out, and so is a group left
    // empty. The preview is the newest desktop crop of the type.
    public function index(): Response
    {
        $counts = $this->visible()
            ->selectRaw('sections.section_type_id, COUNT(*) as total, MAX(sections.id) as newest_id')
            ->groupBy('sections.section_type_id')
            ->get()
            ->keyBy('section_type_id');

        $previews = Section::query()->whereIn('id', $counts->pluck('newest_id'))->get()->keyBy('section_type_id');

        $groups = SectionTypeGroup::query()
            ->with(['types' => fn ($types) => $types->orderBy('position')])
            ->orderBy('position')
            ->get()
            ->map(fn (SectionTypeGroup $group) => [
                'name' => $group->name,
                'types' => $group->types
                    ->filter(fn (SectionType $type) => $counts->has($type->id))
                    ->map(fn (SectionType $type) => [
                        'name' => $type->name,
                        'slug' => $type->slug,
                        'href' => route('sections.show', ['sectionType' => $type->slug]),
                        'count' => (int) $counts[$type->id]->getAttribute('total'),
                        'image' => $this->preview($previews->get($type->id)),
                    ])
                    ->values()
                    ->all(),
            ])
            ->filter(fn (array $group) => $group['types'] !== [])
            ->values()
            ->all();

        return Inertia::render('sections/index', [
            'groups' => $groups,
            'seo' => [
                'title' => 'Website section examples by type',
                'description' => 'Real website sections from live sites, sorted by type: heroes, pricing tables, footers and more. Free to browse, download and copy as a prompt.',
                'canonical' => route('sections.index'),
                'noindex' => $groups === [],
                'image' => null,
                'breadcrumbs' => [
                    ['label' => 'Home', 'href' => route('home')],
                    ['label' => 'Sections', 'href' => null],
                ],
            ],
        ]);
    }

    // ──────────────────────────────────────────────
    // 2. show()
    // ──────────────────────────────────────────────
    // Desktop first. ?device=mobile shows phone crops, which only the
    // sections captured on that device have. A type with no public
    // section is a 404, never a thin empty page.
    public function show(Request $request, SectionType $sectionType): Response
    {
        $device = Device::tryFrom(is_string($request->query('device')) ? $request->query('device') : '') ?? Device::Desktop;

        $paginator = $this->visible()
            ->where('sections.section_type_id', $sectionType->id)
            ->whereNotNull("sections.boxes->{$device->value}")
            ->select('sections.*')
            ->with(['page.website', 'page.pageType', 'sectionType'])
            ->orderByDesc('sections.published_at')
            ->orderByDesc('sections.id')
            ->paginate((int) config('uigarage.public.per_page'))
            ->withQueryString();

        $total = $this->visible()->where('sections.section_type_id', $sectionType->id)->count();
        abort_if($total === 0, 404);

        return Inertia::render('sections/show', [
            'type' => ['name' => $sectionType->name, 'slug' => $sectionType->slug],
            'device' => $device->value,
            'devices' => array_map(fn (Device $d) => $d->value, Device::cases()),
            'sections' => [
                'items' => $paginator->getCollection()->map(fn (Section $section) => $this->card($section, $device))->values()->all(),
                'total' => $paginator->total(),
                'currentPage' => $paginator->currentPage(),
                'lastPage' => $paginator->lastPage(),
                'prevUrl' => $paginator->previousPageUrl(),
                'nextUrl' => $paginator->nextPageUrl(),
            ],
            'seo' => $this->seo($sectionType, $device, $total, $paginator),
        ]);
    }

    // ──────────────────────────────────────────────
    // 3. card()
    // ──────────────────────────────────────────────
    // The card links to the section inside its page (#slug), where the
    // rest of the page gives it context.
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
            'copy' => SectionCopyPayload::build($section, $device),
            'copy_image' => route('downloads.section-clean', $params, false),
        ];
    }

    // ──────────────────────────────────────────────
    // 4. seo()
    // ──────────────────────────────────────────────
    // Indexable from 3 sections (landing_index_threshold). The device
    // switch is a view of the same list, so it is noindex and canonical
    // points to the desktop list.
    /**
     * @param  LengthAwarePaginator<int, Section>  $paginator
     * @return array<string, mixed>
     */
    private function seo(SectionType $type, Device $device, int $total, LengthAwarePaginator $paginator): array
    {
        $base = route('sections.show', ['sectionType' => $type->slug]);
        $title = "{$type->name} examples from real websites";
        $description = "{$total} real {$type->name} sections from live websites. See how top sites design it, then download it or copy it as a prompt for Claude, ChatGPT or Cursor.";

        return [
            'title' => $title,
            'description' => $description,
            'canonical' => $paginator->currentPage() > 1 ? "{$base}?page={$paginator->currentPage()}" : $base,
            'noindex' => $device !== Device::Desktop || $total < (int) config('uigarage.public.landing_index_threshold'),
            'image' => null,
            'heading' => $title,
            'lede' => $description,
            'breadcrumbs' => [
                ['label' => 'Home', 'href' => route('home')],
                ['label' => 'Sections', 'href' => route('sections.index')],
                ['label' => $type->name, 'href' => null],
            ],
        ];
    }

    // ──────────────────────────────────────────────
    // 5. visible()
    // ──────────────────────────────────────────────
    // A section is public when it is visible and its page is public.
    /** @return Builder<Section> */
    private function visible(): Builder
    {
        return Section::query()
            ->publiclyVisible()
            ->whereHas('page', fn (Builder $pages) => $pages->publiclyVisible());
    }

    /** @return array{src: string, width: int, height: int}|null */
    private function preview(?Section $section): ?array
    {
        if ($section === null) {
            return null;
        }
        $device = $section->devices()[0] ?? null;

        return $device ? PublicImage::section($section, $device, 'thumb') : null;
    }
}
