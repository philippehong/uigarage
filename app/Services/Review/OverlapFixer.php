<?php

/**
 * OverlapFixer
 *
 * Fixes overlapping section boxes on a page in review that was captured
 * before the station learned to cut overlaps (PR 54). Two sections that
 * overlap show the same pixels twice and put a label on the text of the
 * section above, so each overlapping pair gets one shared line in the
 * nearest blank space of the master screenshot. A strip with content that
 * belongs to no section joins its neighbours. Lines that do not overlap
 * are not touched. A device an editor already cut by hand is skipped, so
 * saved work always wins. Not logged as a review fix: the editor did
 * nothing, so it must not teach the type check or the station anything.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. fix()            - every device of one page, returns boxes moved
 * 2. fixDevice()      - skip hand-cut or clean devices, run the script, save
 * 3. hasOverlap()     - the station's "partial overlap" and "box at the top of
 *                       a bigger box" rules, in PHP, plus strips that may
 *                       need filling (the script checks their pixels)
 * 4. editedByHand()   - any cut edit logged for this page and device
 * 5. runScript()      - resources/node/fix-overlaps.mjs through Process
 * ---------------------------------------------------------
 *
 * Used by: App\Console\Commands\SectionsFixOverlapsCommand
 *
 * @see station/lib/snap.mjs - snapBoxes(), the rule this reuses
 */

namespace App\Services\Review;

use App\Enums\Device;
use App\Enums\PageStatus;
use App\Exceptions\InvalidSectionCutsException;
use App\Models\Capture;
use App\Models\Page;
use App\Models\Section;
use App\Models\SectionCutEdit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class OverlapFixer
{
    // Same numbers as SNAP in station/lib/snap.mjs: an overlap of a few
    // pixels is rounding, and a box inside another (a sticky header over
    // the hero) is on purpose.
    private const MAX_OVERLAP_PX = 8;

    private const KEEP_PX = 40;

    // Same as SNAP.maxFillPx: taller strips are a block that was not found.
    private const MAX_FILL_PX = 400;

    // ──────────────────────────────────────────────
    // 1. fix()
    // ──────────────────────────────────────────────
    /** @return int how many box pairs were moved on this page */
    public function fix(Page $page, bool $dryRun = false): int
    {
        if ($page->status !== PageStatus::InReview) {
            return 0;
        }

        $moved = 0;
        foreach ($page->captures as $capture) {
            $moved += $this->fixDevice($page, $capture, $dryRun);
        }

        return $moved;
    }

    // ──────────────────────────────────────────────
    // 2. fixDevice()
    // ──────────────────────────────────────────────
    // In a dry run the overlapping pairs are only counted, so no master
    // is read and nothing is saved.
    private function fixDevice(Page $page, Capture $capture, bool $dryRun): int
    {
        $device = $capture->device;
        $sections = $page->sections()->with('sectionType')->get()->filter(fn (Section $section) => $section->box($device) !== null)->keyBy('id');
        $overlaps = $this->hasOverlap($sections, $device, $capture->cssHeight());

        if ($overlaps === 0 || $this->editedByHand($page, $device)) {
            return 0;
        }

        $boxes = [];
        foreach ($sections as $section) {
            $box = $section->box($device);
            if ($box !== null) {
                $boxes[] = ['id' => $section->id, 'type' => $section->sectionType->slug, 'y' => $box['y'], 'height' => $box['height']];
            }
        }

        // A dry run runs the script too, because only the pixels tell a
        // blank strip from one with content, and saves nothing.
        $result = $this->runScript($capture, $boxes);
        if ($dryRun) {
            return $result['moved'];
        }

        DB::transaction(function () use ($result, $sections, $device) {
            foreach ($result['boxes'] as $box) {
                $section = $sections->get($box['id']);
                $before = $section?->box($device);
                if ($section === null || $before === null || ($before['y'] === $box['y'] && $before['height'] === $box['height'])) {
                    continue;
                }

                $section->boxes = [...$section->boxes, $device->value => [...$before, 'y' => $box['y'], 'height' => $box['height']]];
                $section->save();
            }
        });

        return $result['moved'];
    }

    // ──────────────────────────────────────────────
    // 3. hasOverlap()
    // ──────────────────────────────────────────────
    // Neighbours in reading order overlap "partially" when the lower box
    // starts inside the upper one but both still have their own part.
    // A box can also sit at the top of a bigger one (a navbar over the
    // hero, both at y 0): trimTopNested() in station/lib/snap.mjs fixes it.
    /** @param Collection<int, Section> $sections */
    private function hasOverlap(Collection $sections, Device $device, int $pageHeight): int
    {
        $boxes = $sections->map(fn (Section $section) => $section->box($device))->filter()->sortBy('y')->values();
        $count = 0;

        $reach = 0;
        foreach ([...$boxes, ['y' => $pageHeight, 'height' => 0]] as $index => $box) {
            $gap = $box['y'] - $reach;
            if ($index > 0 && $gap > self::MAX_OVERLAP_PX && $gap <= self::MAX_FILL_PX) {
                $count++;
            }
            $reach = max($reach, $box['y'] + $box['height']);
        }

        foreach ($boxes as $i => $small) {
            foreach ($boxes as $j => $big) {
                if ($i === $j || abs($big['y'] - $small['y']) > self::MAX_OVERLAP_PX) {
                    continue;
                }
                $smallBottom = $small['y'] + $small['height'];
                $bigBottom = $big['y'] + $big['height'];
                if ($smallBottom <= $bigBottom - self::KEEP_PX) {
                    $count++;
                }
            }
        }

        for ($index = 1; $index < $boxes->count(); $index++) {
            $upper = $boxes[$index - 1];
            $lower = $boxes[$index];
            $upperBottom = $upper['y'] + $upper['height'];
            $lowerBottom = $lower['y'] + $lower['height'];

            $partial = $upperBottom - $lower['y'] > self::MAX_OVERLAP_PX
                && $lower['y'] >= $upper['y'] + self::KEEP_PX
                && $lowerBottom >= $upperBottom + self::KEEP_PX;

            if ($partial) {
                $count++;
            }
        }

        return $count;
    }

    // ──────────────────────────────────────────────
    // 4. editedByHand()
    // ──────────────────────────────────────────────
    private function editedByHand(Page $page, Device $device): bool
    {
        return SectionCutEdit::query()
            ->where('page_id', $page->id)
            ->where('device', $device->value)
            ->whereIn('action', SectionCutEdit::CUT_ACTIONS)
            ->exists();
    }

    // ──────────────────────────────────────────────
    // 5. runScript()
    // ──────────────────────────────────────────────
    // The master is copied to a temp file first, because the masters disk
    // may not be local, and removed afterwards whatever happens.
    /**
     * @param  list<array{id: int, type: string|null, y: int, height: int}>  $boxes
     * @return array{moved: int, boxes: list<array{id: int, y: int, height: int}>}
     */
    private function runScript(Capture $capture, array $boxes): array
    {
        $file = storage_path('app/tmp/overlaps-'.Str::uuid().'.png');
        File::ensureDirectoryExists(dirname($file));

        try {
            $contents = Storage::disk((string) config('uigarage.publishing.masters_disk'))->get($capture->master_path);
            if ($contents === null) {
                throw new InvalidSectionCutsException("The {$capture->device->label()} screenshot is missing.");
            }
            File::put($file, $contents);

            $result = Process::path(base_path())
                ->timeout(120)
                ->input((string) json_encode(['file' => $file, 'cssHeight' => $capture->cssHeight(), 'boxes' => $boxes]))
                ->run([config('uigarage.publishing.node_binary'), config('uigarage.publishing.overlaps_script')]);
        } finally {
            File::delete($file);
        }

        $decoded = json_decode($result->output(), true);
        if (! is_array($decoded) || ($decoded['ok'] ?? false) !== true || ! is_array($decoded['boxes'] ?? null)) {
            $message = is_array($decoded) && is_string($decoded['message'] ?? null) ? $decoded['message'] : mb_substr($result->errorOutput(), 0, 300);
            throw new InvalidSectionCutsException("The overlap script failed: {$message}");
        }

        $clean = [];
        foreach ($decoded['boxes'] as $box) {
            if (is_array($box) && is_int($box['id'] ?? null) && is_int($box['y'] ?? null) && is_int($box['height'] ?? null)) {
                $clean[] = ['id' => $box['id'], 'y' => $box['y'], 'height' => $box['height']];
            }
        }

        return ['moved' => is_int($decoded['moved'] ?? null) ? $decoded['moved'] : 0, 'boxes' => $clean];
    }
}
