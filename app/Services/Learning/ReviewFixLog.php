<?php

/**
 * ReviewFixLog
 *
 * Writes one row of the review fix log (section_cut_edits) for every fix
 * an editor makes: cut changes from the cut editor, type changes, and
 * rejections (spec 008, story 1). Each row carries a context snapshot of
 * the block, taken from the section's DOM data, so the fix still reads
 * well after the section is deleted or the page is captured again.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. record()   - save one fix row
 * 2. context()  - the block snapshot stored with it
 * 3. words()    - short, clean text from the DOM data
 * ---------------------------------------------------------
 *
 * Used by: SectionCutService (cut fixes), PageReviewService (type and
 *          reject fixes)
 *
 * @see App\Services\Learning\PageMemory - reads cut and type fixes on recapture
 * @see App\Services\Learning\FixExamples - picks retype fixes for the AI
 * @see App\Console\Commands\ReviewLessonsCommand - the report
 */

namespace App\Services\Learning;

use App\Enums\Device;
use App\Models\Page;
use App\Models\Section;
use App\Models\SectionCutEdit;
use App\Models\User;
use App\Services\Station\CaptureLessons;
use Illuminate\Support\Str;

class ReviewFixLog
{
    // ──────────────────────────────────────────────
    // 1. record()
    // ──────────────────────────────────────────────
    /**
     * @param  array<string, int>|null  $boxBefore
     * @param  array<string, int>|null  $boxAfter
     */
    public function record(
        Page $page,
        ?User $editor,
        string $action,
        Section $section,
        ?Device $device = null,
        ?array $boxBefore = null,
        ?array $boxAfter = null,
        ?string $typeBefore = null,
        ?string $typeAfter = null,
        ?int $sectionId = null,
    ): SectionCutEdit {
        $edit = $page->cutEdits()->make([
            'section_id' => $sectionId ?? $section->id,
            // Type and reject fixes are about the block, not one device:
            // they are logged on desktop, the reference view.
            'device' => ($device ?? Device::Desktop)->value,
            'action' => $action,
            'heading' => CaptureLessons::headingKey($section) ?: null,
            'box_before' => $boxBefore === null ? null : ['y' => $boxBefore['y'], 'height' => $boxBefore['height']],
            'box_after' => $boxAfter === null ? null : ['y' => $boxAfter['y'], 'height' => $boxAfter['height']],
            'type_before' => $typeBefore,
            'type_after' => $typeAfter,
            'context' => $this->context($page, $section, $device ?? Device::Desktop),
        ]);
        $edit->website_id = $page->website_id;
        $edit->user_id = $editor?->id;
        $edit->save();

        return $edit;
    }

    // ──────────────────────────────────────────────
    // 2. context()
    // ──────────────────────────────────────────────
    // A few hundred bytes per fix: enough to compare a new block with this
    // one (FixExamples) and to tell whether a recaptured page still has the
    // same height (PageMemory), without copying the whole layout tree.
    /** @return array<string, mixed> */
    public function context(Page $page, Section $section, Device $device): array
    {
        $data = $section->structured_data ?? [];
        $copy = (array) ($data['copy'] ?? []);
        $box = $section->box($device);
        $pageHeight = $page->capture($device)?->cssHeight();

        return array_filter([
            'path' => $page->path,
            'page_type' => $page->pageType?->slug,
            'type' => $section->sectionType->slug,
            'headings' => $this->words($copy['headings'] ?? [], 3),
            'headline' => $this->words([$copy['headline'] ?? null], 1)[0] ?? null,
            'buttons' => $this->words($copy['buttons'] ?? [], 4),
            'landmark' => $section->landmark,
            'counts' => $data['counts'] ?? null,
            'position' => $section->position,
            'sections' => $page->sections()->count(),
            'page_height' => $pageHeight,
            'top_share' => $box !== null && $pageHeight ? round($box['y'] / $pageHeight, 3) : null,
            'height_share' => $box !== null && $pageHeight ? round($box['height'] / $pageHeight, 3) : null,
            'reason' => $section->rejection_reason,
        ], fn ($value) => $value !== null && $value !== []);
    }

    // ──────────────────────────────────────────────
    // 3. words()
    // ──────────────────────────────────────────────
    /** @return list<string> */
    private function words(mixed $values, int $limit): array
    {
        return array_values(collect(is_array($values) ? $values : [])
            ->filter(fn ($value) => is_string($value) && trim($value) !== '')
            ->map(fn (string $value) => Str::limit(trim((string) preg_replace('/\s+/', ' ', $value)), 120, ''))
            ->take($limit)
            ->all());
    }
}
