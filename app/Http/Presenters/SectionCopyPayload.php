<?php

/**
 * SectionCopyPayload
 *
 * The JSON a visitor copies with "Copy to AI" next to the section image
 * (spec 002, FR-010). Versioned, public data only: no storage paths, no
 * master paths, no internal ids, no review data.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. VERSION   - bump only when a field is removed or changes meaning
 * 2. build()   - the payload for one section
 * ---------------------------------------------------------
 *
 * @see specs/002-page-first-browsing/contracts/copy-to-ai-payload.md
 * @see resources/js/lib/copy-to-ai.ts - puts it on the clipboard
 */

namespace App\Http\Presenters;

use App\Enums\Device;
use App\Models\Section;

class SectionCopyPayload
{
    // ──────────────────────────────────────────────
    // 1. VERSION
    // ──────────────────────────────────────────────
    public const VERSION = 1;

    // ──────────────────────────────────────────────
    // 2. build()
    // ──────────────────────────────────────────────
    // Expects section.page.website.industry, section.page.pageType,
    // section.sectionType, styles and keywords loaded. Empty values are
    // null or [] so every field is always present for the reader's AI.
    /** @return array<string, mixed> */
    public static function build(Section $section, Device $device): array
    {
        $page = $section->page;
        $website = $page->website;
        $box = $section->box($device);

        return [
            'uigarage' => 'section',
            'version' => self::VERSION,
            'website' => [
                'name' => $website->name,
                'domain' => $website->domain,
                'industry' => $website->industry?->name,
            ],
            'page' => [
                'title' => $page->title,
                'type' => $page->pageType?->name,
                'url' => $page->url,
            ],
            'section' => [
                'type' => $section->sectionType->name,
                'title' => $section->title,
                'description' => $section->description,
                'position' => $section->position,
                'layout_notes' => $section->layout_notes,
                'palette' => array_map(fn (array $color) => $color['hex'], $section->palette ?? []),
                // The section's own styles first, then the website's, which
                // apply to every section of the site (spec 004, US3).
                'styles' => $section->styles->pluck('name')->merge($website->styles->pluck('name'))->unique()->values()->all(),
                'keywords' => $section->keywords->pluck('name')->values()->all(),
                'structured_data' => $section->structured_data,
            ],
            'source' => PageCardPresenter::url($page).'#'.$section->slug,
            'image' => [
                'device' => $device->value,
                'width' => $box['width'] ?? null,
                'height' => $box['height'] ?? null,
            ],
        ];
    }
}
