<?php

/**
 * SectionCopyPayload
 *
 * The section data behind "Copy prompt" (spec 002, FR-010). The browser
 * turns it into a plain-text prompt (resources/js/lib/section-prompt.ts);
 * people no longer copy this JSON itself (2026-12-12). Versioned, public
 * data only: no storage paths, no master paths, no internal ids, no
 * review data.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. VERSION   - bump only when a field is removed or changes meaning
 * 2. build()   - the payload for one section
 * ---------------------------------------------------------
 *
 * @see specs/002-page-first-browsing/contracts/copy-to-ai-payload.md
 * @see resources/js/lib/section-prompt.ts - turns it into the prompt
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
    // Expects section.page.website.industry and styles, section.page.pageType,
    // section.sectionType, styles and keywords loaded. Empty values are
    // null or [] so every field is always present for the reader's AI.
    // Style belongs to the whole website (spec 004), so a section without
    // its own styles carries the website's.
    /** @return array<string, mixed> */
    public static function build(Section $section, Device $device): array
    {
        $page = $section->page;
        $website = $page->website;
        $box = $section->box($device);
        $websiteStyles = $website->styles->pluck('name')->values()->all();
        $sectionStyles = $section->styles->pluck('name')->values()->all();

        return [
            'uigarage' => 'section',
            'version' => self::VERSION,
            'website' => [
                'name' => $website->name,
                'domain' => $website->domain,
                'industry' => $website->industry?->name,
                'styles' => $websiteStyles,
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
                'styles' => $sectionStyles !== [] ? $sectionStyles : $websiteStyles,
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
