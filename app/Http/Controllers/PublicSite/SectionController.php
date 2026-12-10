<?php

/**
 * SectionController
 *
 * One public section page at /sites/{website}/{page}/{section}. Only a
 * published, visible section of a published page answers. Everything
 * else is a 404, so hidden or unreviewed work never leaks.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke()  - check visibility, render with similar sections
 * 2. similar()   - newest sections of the same type, from other pages
 * 3. seo()       - title, description, canonical, breadcrumbs
 * ---------------------------------------------------------
 *
 * @see App\Http\Presenters\SectionDetailPresenter - page payload
 * @see resources/js/pages/sections/show.tsx       - the page
 */

namespace App\Http\Controllers\PublicSite;

use App\Enums\Device;
use App\Enums\PageStatus;
use App\Http\Controllers\Controller;
use App\Http\Presenters\SectionCardPresenter;
use App\Http\Presenters\SectionDetailPresenter;
use App\Models\Page;
use App\Models\Section;
use App\Models\Website;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class SectionController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    // Scoped bindings already make sure the page belongs to the website
    // and the section to the page.
    public function __invoke(Website $website, Page $page, Section $section): Response
    {
        abort_unless(
            $page->status === PageStatus::Published && $section->published_at !== null && ! $section->is_hidden,
            404,
        );

        $section->setRelation('page', $page->setRelation('website', $website));

        return Inertia::render('sections/show', [
            'section' => SectionDetailPresenter::present($section),
            'similar' => $this->similar($section),
            'seo' => $this->seo($section),
        ]);
    }

    // ──────────────────────────────────────────────
    // 2. similar()
    // ──────────────────────────────────────────────
    /** @return list<array<string, mixed>> */
    private function similar(Section $section): array
    {
        return array_values(Section::query()
            ->publiclyVisible()
            ->where('section_type_id', $section->section_type_id)
            ->whereKeyNot($section->id)
            ->with(['page.website.industry', 'sectionType'])
            ->latest('published_at')
            ->limit(4)
            ->get()
            ->map(fn (Section $similar) => SectionCardPresenter::present($similar))
            ->all());
    }

    // ──────────────────────────────────────────────
    // 3. seo()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    private function seo(Section $section): array
    {
        $type = $section->sectionType;
        $website = $section->page->website;
        $title = $section->title ?: SectionCardPresenter::fallbackTitle($section);

        // Untitled sections get "Pricing table section from Acme". Off the
        // home page the page type is added ("Acme pricing page"), so two
        // pages of one website rarely share a title.
        $pageType = $section->page->pageType;
        $source = $pageType === null || $pageType->slug === 'home'
            ? $website->name
            : "{$website->name} ".Str::lower($pageType->name).' page';
        $seoTitle = $section->title
            ? "{$section->title}: {$type->name} section from {$source}"
            : "{$type->name} section from {$source}";

        return [
            'title' => $seoTitle,
            'description' => Str::limit($section->description ?: "{$type->name} section from {$website->name}, captured from the live site and tagged.", 155),
            'canonical' => SectionCardPresenter::url($section),
            'noindex' => false,
            'image' => SectionCardPresenter::image($section, Device::Desktop, 'large')['src'] ?? null,
            'breadcrumbs' => [
                ['label' => 'Home', 'href' => route('home')],
                ['label' => 'Sections', 'href' => route('sections.index')],
                ['label' => $type->name, 'href' => route('sections.type', ['type' => $type->slug])],
                ['label' => $title, 'href' => null],
            ],
        ];
    }
}
