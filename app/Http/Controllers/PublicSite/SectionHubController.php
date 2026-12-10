<?php

/**
 * SectionHubController
 *
 * The public gallery of sections: /sections for all of them and
 * /sections/{type} for one type, with filters, 24 per page and the SEO
 * rules from spec FR-027 and FR-029.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke()      - query, paginate, render
 * 2. typeOptions()   - section types that have results, with counts
 * 3. seo()           - title, description, canonical, robots, breadcrumbs
 * ---------------------------------------------------------
 *
 * @see App\Services\PublicSite\SectionHubFilters  - filter rules
 * @see App\Http\Presenters\SectionCardPresenter   - card payload
 * @see resources/js/pages/sections/index.tsx      - the page
 */

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Http\Presenters\SectionCardPresenter;
use App\Models\Section;
use App\Models\SectionType;
use App\Services\PublicSite\SectionHubFilters;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

class SectionHubController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    // An unknown type slug never gets here: route model binding answers
    // 404 first.
    public function __invoke(Request $request, ?SectionType $type = null): Response
    {
        $filters = SectionHubFilters::fromQuery($request, $type);

        /** @var LengthAwarePaginator<int, Section> $paginator */
        $paginator = $filters->apply($filters->baseQuery())
            ->with(['page.website.industry', 'sectionType'])
            ->orderByDesc('sections.published_at')
            ->orderByDesc('sections.id')
            ->paginate((int) config('uigarage.public.per_page'))
            ->withQueryString();

        return Inertia::render('sections/index', [
            'type' => $type ? ['name' => $type->name, 'slug' => $type->slug] : null,
            'sections' => [
                'items' => $paginator->getCollection()->map(fn (Section $section) => SectionCardPresenter::present($section))->values()->all(),
                'total' => $paginator->total(),
                'currentPage' => $paginator->currentPage(),
                'lastPage' => $paginator->lastPage(),
                'prevUrl' => $paginator->previousPageUrl(),
                'nextUrl' => $paginator->nextPageUrl(),
            ],
            'filters' => [
                'active' => $filters->active(),
                'options' => $filters->options(),
                'baseUrl' => $type ? route('sections.type', ['type' => $type->slug]) : route('sections.index'),
            ],
            'types' => $this->typeOptions(),
            'seo' => $this->seo($type, $filters, $paginator),
        ]);
    }

    // ──────────────────────────────────────────────
    // 2. typeOptions()
    // ──────────────────────────────────────────────
    /** @return list<array{slug: string, name: string, group: string|null, count: int, href: string}> */
    private function typeOptions(): array
    {
        $counts = Section::query()
            ->publiclyVisible()
            ->groupBy('section_type_id')
            ->selectRaw('section_type_id, count(*) as total')
            ->pluck('total', 'section_type_id');

        return array_values(SectionType::query()
            ->with('group')
            ->whereIn('id', $counts->keys())
            ->orderBy('position')
            ->get()
            ->map(fn (SectionType $type) => [
                'slug' => $type->slug,
                'name' => $type->name,
                'group' => $type->group?->name,
                'count' => (int) $counts[$type->id],
                'href' => route('sections.type', ['type' => $type->slug]),
            ])->all());
    }

    // ──────────────────────────────────────────────
    // 3. seo()
    // ──────────────────────────────────────────────
    // Thin hubs (under 12 results) and any filtered view are noindex, so
    // search engines only see pages worth landing on. Page 2+ keeps its
    // page number in the canonical URL.
    /**
     * @param  LengthAwarePaginator<int, Section>  $paginator
     * @return array<string, mixed>
     */
    private function seo(?SectionType $type, SectionHubFilters $filters, LengthAwarePaginator $paginator): array
    {
        $base = $type ? route('sections.type', ['type' => $type->slug]) : route('sections.index');
        $name = $type ? $type->name : 'Website';

        return [
            'title' => "{$name} sections from real websites",
            'description' => $type
                ? "Browse {$type->name} sections from real websites, split out and tagged by industry, style, color and device."
                : 'Browse sections from real websites, split out and tagged by type, industry, style, color and device.',
            'canonical' => $paginator->currentPage() > 1 ? "{$base}?page={$paginator->currentPage()}" : $base,
            'noindex' => $filters->isFiltered() || $paginator->total() < (int) config('uigarage.public.index_threshold'),
            'image' => null,
            'breadcrumbs' => [
                ['label' => 'Home', 'href' => route('home')],
                ['label' => 'Sections', 'href' => $type ? route('sections.index') : null],
                ...($type ? [['label' => $type->name, 'href' => null]] : []),
            ],
        ];
    }
}
