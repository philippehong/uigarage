<?php

/**
 * PageMemory
 *
 * When the station captures a page again, the editor's earlier fixes on
 * that page are replayed on the new sections, so their work is never
 * redone (spec 008, story 2). Blocks are matched by their first heading,
 * the same key CaptureLessons uses.
 *
 * What is replayed:
 * - Types and names an editor chose, on every matching block.
 * - Cuts, per device, only when the editor changed cuts on that device
 *   and the new screenshot is about as tall as the one they fixed
 *   (within 2% or 40 CSS px). Then matching blocks get the editor's
 *   boxes, blocks the editor removed are removed again, and sections the
 *   editor drew by hand are drawn again where nothing covers them.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings          - height tolerance, smallest section
 * 2. remember()        - read the old sections and fixes before the write
 * 3. apply()           - replay them on the new sections
 * 4. applyTypes()      - types and names
 * 5. applyCuts()       - boxes, removals and hand-drawn sections per device
 * 6. fitBoxes()        - make one device's boxes stop overlapping
 * 7. sameHeight()      - is the new screenshot close enough to the old one
 * ---------------------------------------------------------
 *
 * Used by: App\Services\Station\StationResultWriter::write()
 *
 * @see App\Services\Learning\ReviewFixLog - the fixes it reads
 * @see App\Services\Station\CaptureLessons::headingKey() - the match key
 */

namespace App\Services\Learning;

use App\Enums\Device;
use App\Models\Page;
use App\Models\Section;
use App\Models\SectionCutEdit;
use App\Services\Review\SectionCutService;
use App\Services\Station\CaptureLessons;
use Illuminate\Support\Collection;

class PageMemory
{
    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    // A screenshot that grew or shrank more than this has moved content:
    // old pixel positions would cut through the wrong blocks.
    public const HEIGHT_TOLERANCE_SHARE = 0.02;

    public const HEIGHT_TOLERANCE_PX = 40;

    // Same floor as the cut editor (spec 007).
    public const MIN_HEIGHT = 20;

    public function __construct(private readonly SectionCutService $cuts) {}

    // ──────────────────────────────────────────────
    // 2. remember()
    // ──────────────────────────────────────────────
    // Called inside the write, before the old sections are deleted. Null
    // when there is nothing to replay (a first capture).
    /** @return array{blocks: list<array<string, mixed>>, devices: array<string, array{page_height: int, removed: list<string>, added: list<array<string, mixed>>}>}|null */
    public function remember(Page $page): ?array
    {
        $old = $page->sections()->orderBy('position')->get();
        if ($old->isEmpty()) {
            return null;
        }

        $blocks = array_values($old->map(fn (Section $section) => [
            'key' => CaptureLessons::headingKey($section),
            'type_id' => $section->section_type_id,
            // An editor's type: chosen directly, replayed from memory, or
            // changed before spec 008 (ai_suggestions keeps the old value).
            'keep_type' => in_array($section->type_source, [Section::TYPE_FROM_EDITOR, Section::TYPE_FROM_MEMORY], true)
                || isset($section->ai_suggestions['section_type_id']),
            'title' => array_key_exists('title', $section->ai_suggestions ?? []) && filled($section->title) ? $section->title : null,
            'boxes' => $section->boxes,
        ])->filter(fn (array $block) => $block['key'] !== '')->all());

        return ['blocks' => $blocks, 'devices' => $this->editedDevices($page, $old)];
    }

    // Devices whose cuts an editor changed, with the page height they saw.
    /**
     * @param  Collection<int, Section>  $old
     * @return array<string, array{page_height: int, removed: list<string>, added: list<array<string, mixed>>}>
     */
    private function editedDevices(Page $page, Collection $old): array
    {
        $byId = $old->keyBy('id');
        $devices = [];

        $edits = $page->cutEdits()->whereIn('action', SectionCutEdit::CUT_ACTIONS)->orderBy('id')->get();
        foreach ($edits->groupBy('device') as $device => $rows) {
            // The newest fix says how tall the page was when it was fixed.
            $height = (int) ($rows->last()?->context['page_height'] ?? 0);
            if ($height <= 0) {
                continue;
            }

            $removed = $rows->where('action', SectionCutEdit::REMOVE)->pluck('heading')->filter()->unique()->values()->all();
            $added = $rows->where('action', SectionCutEdit::ADD)
                ->map(fn (SectionCutEdit $edit) => $byId->get((int) $edit->section_id))
                ->filter(fn (?Section $section) => $section?->box(Device::from((string) $device)) !== null)
                ->map(fn (Section $section) => [
                    'type_id' => $section->section_type_id,
                    'box' => $section->box(Device::from((string) $device)),
                ])
                ->values()->all();

            $devices[(string) $device] = ['page_height' => $height, 'removed' => array_values(array_map('strval', $removed)), 'added' => array_values($added)];
        }

        return $devices;
    }

    // ──────────────────────────────────────────────
    // 3. apply()
    // ──────────────────────────────────────────────
    // Returns how many sections changed, for the log line.
    /** @param array{blocks: list<array<string, mixed>>, devices: array<string, array{page_height: int, removed: list<string>, added: list<array<string, mixed>>}>} $memory */
    public function apply(Page $page, array $memory): int
    {
        $sections = $page->sections()->orderBy('position')->get();

        // Each old block is used once, top to bottom, so two "Pricing"
        // headings map to the two old "Pricing" blocks in order.
        $unused = collect($memory['blocks']);
        $matches = [];
        foreach ($sections as $section) {
            $key = CaptureLessons::headingKey($section);
            $index = $key === '' ? false : $unused->search(fn (array $block) => $block['key'] === $key);
            if ($index !== false) {
                $matches[$section->id] = $unused->pull($index);
            }
        }

        $changed = $this->applyTypes($sections, $matches);
        foreach ($memory['devices'] as $device => $fixes) {
            $changed += $this->applyCuts($page, Device::from($device), $fixes, $matches);
        }

        if ($changed > 0) {
            $this->cuts->renumber($page);
            $page->low_confidence_count = (int) $page->sections()->get()->sum(fn (Section $section) => count($section->low_confidence_fields ?? []));
            $page->save();
        }

        return $changed;
    }

    // ──────────────────────────────────────────────
    // 4. applyTypes()
    // ──────────────────────────────────────────────
    // An editor already checked these types, so they are no longer "AI
    // unsure" on the review screen.
    /**
     * @param  Collection<int, Section>  $sections
     * @param  array<int, array<string, mixed>>  $matches
     */
    private function applyTypes(Collection $sections, array $matches): int
    {
        $changed = 0;
        foreach ($sections as $section) {
            $block = $matches[$section->id] ?? null;
            if ($block === null) {
                continue;
            }

            if ($block['keep_type']) {
                $section->section_type_id = (int) $block['type_id'];
                $section->type_source = Section::TYPE_FROM_MEMORY;
                $section->low_confidence_fields = array_values(array_diff($section->low_confidence_fields ?? [], ['section_type']));
            }
            if ($block['title'] !== null) {
                $section->title = (string) $block['title'];
            }

            if ($section->isDirty()) {
                $section->save();
                $changed++;
            }
        }

        return $changed;
    }

    // ──────────────────────────────────────────────
    // 5. applyCuts()
    // ──────────────────────────────────────────────
    /**
     * @param  array{page_height: int, removed: list<string>, added: list<array<string, mixed>>}  $fixes
     * @param  array<int, array<string, mixed>>  $matches
     */
    private function applyCuts(Page $page, Device $device, array $fixes, array $matches): int
    {
        // Read fresh: the masters were uploaded after this page was loaded.
        $capture = $page->captures()->where('device', $device->value)->first();
        if ($capture === null || ! self::sameHeight($fixes['page_height'], $capture->cssHeight())) {
            return 0;
        }

        $sections = $page->sections()->get()->keyBy('id');
        $rows = [];
        foreach ($sections as $section) {
            $box = $section->box($device);
            $block = $matches[$section->id] ?? null;
            $remembered = $block['boxes'][$device->value] ?? null;

            if ($remembered !== null && $box !== null) {
                $rows[$section->id] = ['y' => (int) $remembered['y'], 'height' => (int) $remembered['height'], 'remembered' => true];
            } elseif ($box !== null && ! in_array(CaptureLessons::headingKey($section), $fixes['removed'], true)) {
                $rows[$section->id] = ['y' => $box['y'], 'height' => $box['height'], 'remembered' => false];
            }
        }

        // Hand-drawn sections come back where no new section covers them.
        $width = $capture->css_width;
        foreach ($fixes['added'] as $added) {
            $box = $added['box'];
            if ($this->covered($box, $rows)) {
                continue;
            }
            $section = $page->sections()->create([
                'position' => 2_000_000 + count($rows),
                'slug' => 'memory-'.uniqid(),
                'section_type_id' => (int) $added['type_id'],
                'type_source' => Section::TYPE_FROM_MEMORY,
                'boxes' => [$device->value => ['x' => 0, 'y' => (int) $box['y'], 'width' => $width ?: (int) $box['width'], 'height' => (int) $box['height']]],
            ]);
            $sections->put($section->id, $section);
            $rows[$section->id] = ['y' => (int) $box['y'], 'height' => (int) $box['height'], 'remembered' => true];
        }

        $fitted = self::fitBoxes($rows);

        $changed = 0;
        foreach ($sections as $id => $section) {
            $boxes = $section->boxes;
            $current = $boxes[$device->value] ?? null;
            if (isset($fitted[$id])) {
                $boxes[$device->value] = [
                    'x' => (int) ($current['x'] ?? 0),
                    'y' => $fitted[$id]['y'],
                    'width' => (int) ($current['width'] ?? ($width ?: 0)),
                    'height' => $fitted[$id]['height'],
                ];
            } else {
                unset($boxes[$device->value]);
            }

            if ($boxes === $section->boxes) {
                continue;
            }
            $changed++;

            // A section left with no box on any device is gone.
            if ($boxes === []) {
                $section->delete();

                continue;
            }
            $section->boxes = $boxes;
            $section->save();
        }

        return $changed;
    }

    /**
     * @param  array{y: int, height: int}  $box
     * @param  array<int, array{y: int, height: int, remembered: bool}>  $rows
     */
    private function covered(array $box, array $rows): bool
    {
        foreach ($rows as $row) {
            $overlap = min($box['y'] + $box['height'], $row['y'] + $row['height']) - max($box['y'], $row['y']);
            if ($overlap > $box['height'] / 2) {
                return true;
            }
        }

        return false;
    }

    // ──────────────────────────────────────────────
    // 6. fitBoxes()
    // ──────────────────────────────────────────────
    // Remembered boxes win: when one overlaps a station box, the station
    // box gives way. Two boxes of the same kind: the lower one starts
    // where the upper one ends. A box squeezed under 20 px is dropped.
    /**
     * @param  array<int, array{y: int, height: int, remembered: bool}>  $rows
     * @return array<int, array{y: int, height: int}>
     */
    public static function fitBoxes(array $rows): array
    {
        uasort($rows, fn (array $a, array $b) => [$a['y'], $b['remembered']] <=> [$b['y'], $a['remembered']]);

        $kept = [];
        $previousId = null;
        foreach ($rows as $id => $row) {
            if ($previousId !== null) {
                $previous = $kept[$previousId];
                $previousEnd = $previous['y'] + $previous['height'];

                if ($row['y'] < $previousEnd) {
                    if ($row['remembered'] && ! $previous['remembered']) {
                        $kept[$previousId]['height'] = $row['y'] - $previous['y'];
                        if ($kept[$previousId]['height'] < self::MIN_HEIGHT) {
                            unset($kept[$previousId]);
                            $previousId = array_key_last($kept);
                        }
                    } else {
                        $end = $row['y'] + $row['height'];
                        $row['y'] = $previousEnd;
                        $row['height'] = $end - $previousEnd;
                    }
                }
            }

            if ($row['height'] < self::MIN_HEIGHT) {
                continue;
            }
            $kept[$id] = $row;
            $previousId = $id;
        }

        return array_map(fn (array $row) => ['y' => (int) $row['y'], 'height' => (int) $row['height']], $kept);
    }

    // ──────────────────────────────────────────────
    // 7. sameHeight()
    // ──────────────────────────────────────────────
    public static function sameHeight(int $old, int $new): bool
    {
        return abs($old - $new) <= max(self::HEIGHT_TOLERANCE_PX, $old * self::HEIGHT_TOLERANCE_SHARE);
    }
}
