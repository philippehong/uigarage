<?php

/**
 * CaptureLessons
 *
 * Turns editor decisions from review into rules the station applies on
 * its next capture, with no one running a command. Two kinds:
 *
 * - type_by_heading: an editor changed a section's type, so a block with
 *   the same first heading gets the corrected type next time.
 *   ("What our customers say" was Features grid, editor said Testimonials.)
 * - skip_headings: an editor rejected a section as not a real section, so
 *   a block with the same heading is left out next time. Learned per
 *   website (a promo banner repeats on every Stripe page), or everywhere
 *   once 3 different websites rejected it.
 *
 * A rejection for a bad cut ("two sections", "cut at the logos") is not
 * learned as a skip: the section is real, only the box was wrong.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings           - global skip threshold, bad-cut words
 * 2. for()              - the lessons sent with one website's work
 * 3. typeByHeading()    - majority corrected type per heading
 * 4. skipHeadings()     - rejected headings for this site or everywhere
 * 5. headingKey()       - the normalised heading both sides compare
 * ---------------------------------------------------------
 *
 * Used by: NextWebsiteController (sent to the station with the work)
 *
 * @see station/lib/sections.mjs buildSections() - applies the lessons
 * @see App\Console\Commands\ReviewLessonsCommand - the same data, as a report
 */

namespace App\Services\Station;

use App\Models\Section;
use App\Models\SectionType;
use App\Models\Website;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class CaptureLessons
{
    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    // A heading rejected on 3 different websites is skipped everywhere.
    public const GLOBAL_SKIP_SITES = 3;

    // Words that mean "the box was wrong", not "this is not a section".
    private const BAD_CUT_WORDS = ['cut', 'split', 'merge', 'crop', 'two sections', 'boundary', 'too tall', 'too short'];

    // ──────────────────────────────────────────────
    // 2. for()
    // ──────────────────────────────────────────────
    /** @return array{version: int, type_by_heading: array<string, string>, skip_headings: list<string>} */
    public function for(Website $website): array
    {
        return [
            'version' => 1,
            'type_by_heading' => $this->typeByHeading(),
            'skip_headings' => $this->skipHeadings($website),
        ];
    }

    // ──────────────────────────────────────────────
    // 3. typeByHeading()
    // ──────────────────────────────────────────────
    // ai_suggestions.section_type_id only exists when an editor changed the
    // type. When editors disagree on a heading, the most common type wins;
    // a tie teaches nothing.
    /** @return array<string, string> */
    public function typeByHeading(): array
    {
        $slugs = SectionType::query()->pluck('slug', 'id');

        return Section::query()
            ->whereNotNull('ai_suggestions')
            ->get(['id', 'section_type_id', 'ai_suggestions', 'structured_data'])
            ->filter(fn (Section $section) => isset($section->ai_suggestions['section_type_id'])
                && (int) $section->ai_suggestions['section_type_id'] !== $section->section_type_id)
            ->groupBy(fn (Section $section) => self::headingKey($section))
            ->forget('')
            ->map(function (Collection $group) use ($slugs) {
                $votes = $group->countBy('section_type_id')->sortDesc();
                $top = $votes->values();

                return $top->count() > 1 && $top[0] === $top[1] ? null : $slugs[(int) $votes->keys()->first()] ?? null;
            })
            ->filter()
            ->sortKeys()
            ->all();
    }

    // ──────────────────────────────────────────────
    // 4. skipHeadings()
    // ──────────────────────────────────────────────
    /** @return list<string> */
    public function skipHeadings(Website $website): array
    {
        $rejected = Section::query()
            ->with('page:id,website_id')
            ->where('is_hidden', true)
            ->whereNotNull('rejection_reason')
            ->get(['id', 'page_id', 'structured_data', 'rejection_reason'])
            ->reject(fn (Section $section) => Str::contains(Str::lower((string) $section->rejection_reason), self::BAD_CUT_WORDS))
            ->groupBy(fn (Section $section) => self::headingKey($section))
            ->forget('');

        return array_values($rejected
            ->filter(function (Collection $group) use ($website) {
                $sites = $group->pluck('page.website_id')->unique();

                return $sites->contains($website->id) || $sites->count() >= self::GLOBAL_SKIP_SITES;
            })
            ->keys()
            ->map(fn ($key) => (string) $key)
            ->sort()
            ->all());
    }

    // ──────────────────────────────────────────────
    // 5. headingKey()
    // ──────────────────────────────────────────────
    // Lowercase, spaces collapsed, 120 chars. The station's headingKey()
    // in sections.mjs must stay identical, or nothing will match.
    public static function headingKey(Section $section): string
    {
        $heading = $section->structured_data['copy']['headings'][0] ?? '';

        return mb_substr(trim((string) preg_replace('/\s+/', ' ', mb_strtolower(is_string($heading) ? $heading : ''))), 0, 120);
    }
}
