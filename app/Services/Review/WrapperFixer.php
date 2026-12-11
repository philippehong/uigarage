<?php

/**
 * WrapperFixer
 *
 * Removes wrapper sections from pages in review captured before the
 * station dropped them. A wrapper is a section that holds 2 or more other
 * sections that together cover most of its height (on desktop): the same
 * pixels twice. Stripe Enterprise had one from under the hero to the
 * bottom of the page, footer included. Same rule as dropWrappers() in
 * station/lib/sections.mjs.
 *
 * A wrapper on a page an editor cut by hand (on any device it has) is
 * left alone, so saved work always wins. Not logged as a review fix: the
 * editor did nothing, so it must not teach the station to skip a heading.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings   - the same numbers as WRAPPER in sections.mjs
 * 2. fix()      - delete the wrappers of one page, returns how many
 * 3. wrappers() - the wrapper sections of one page
 * 4. editedByHand() - any cut edit on a device the section has
 * ---------------------------------------------------------
 *
 * Used by: App\Console\Commands\SectionsDropWrappersCommand
 *
 * @see station/lib/sections.mjs - dropWrappers(), the station's rule
 */

namespace App\Services\Review;

use App\Enums\Device;
use App\Enums\PageStatus;
use App\Models\Page;
use App\Models\Section;
use App\Models\SectionCutEdit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class WrapperFixer
{
    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    private const MIN_INSIDE = 2;

    private const MIN_COVER = 0.8;

    private const SLACK_PX = 4;

    public function __construct(private readonly SectionCutService $cuts) {}

    // ──────────────────────────────────────────────
    // 2. fix()
    // ──────────────────────────────────────────────
    public function fix(Page $page, bool $dryRun = false): int
    {
        if ($page->status !== PageStatus::InReview) {
            return 0;
        }

        $wrappers = $this->wrappers($page)->reject(fn (Section $section) => $this->editedByHand($page, $section));
        if ($dryRun || $wrappers->isEmpty()) {
            return $wrappers->count();
        }

        DB::transaction(function () use ($page, $wrappers) {
            $wrappers->each(fn (Section $section) => $section->delete());
            $this->cuts->renumber($page);
        });

        return $wrappers->count();
    }

    // ──────────────────────────────────────────────
    // 3. wrappers()
    // ──────────────────────────────────────────────
    /** @return Collection<int, Section> */
    public function wrappers(Page $page): Collection
    {
        $sections = $page->sections()->get()->filter(fn (Section $section) => $section->box(Device::Desktop) !== null)->values();

        return $sections->filter(function (Section $outer) use ($sections) {
            $o = $outer->box(Device::Desktop);
            if ($o === null || $o['height'] <= 0) {
                return false;
            }

            $inside = $sections
                ->reject(fn (Section $inner) => $inner->is($outer))
                ->map(fn (Section $inner) => $inner->box(Device::Desktop))
                ->filter(fn (?array $i) => $i !== null
                    && $i['height'] < $o['height']
                    && $i['y'] >= $o['y'] - self::SLACK_PX
                    && $i['y'] + $i['height'] <= $o['y'] + $o['height'] + self::SLACK_PX)
                ->sortBy('y')
                ->values();
            if ($inside->count() < self::MIN_INSIDE) {
                return false;
            }

            // Height covered by the sections inside, overlaps counted once.
            $covered = 0;
            $reached = $o['y'];
            foreach ($inside as $i) {
                $top = max($i['y'], $reached);
                $bottom = min($i['y'] + $i['height'], $o['y'] + $o['height']);
                $covered += max(0, $bottom - $top);
                $reached = max($reached, $bottom);
            }

            return $covered / $o['height'] >= self::MIN_COVER;
        })->values();
    }

    // ──────────────────────────────────────────────
    // 4. editedByHand()
    // ──────────────────────────────────────────────
    private function editedByHand(Page $page, Section $section): bool
    {
        return SectionCutEdit::query()
            ->where('page_id', $page->id)
            ->whereIn('device', array_map(fn (Device $device) => $device->value, $section->devices()))
            ->whereIn('action', SectionCutEdit::CUT_ACTIONS)
            ->exists();
    }
}
