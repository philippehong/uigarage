<?php

/**
 * SectionCutService
 *
 * Saves the cut lines an editor drew on the review screen (spec 007).
 * The screen sends the end state for one device: the sections from top
 * to bottom, each with its top and bottom in CSS px. Existing sections
 * keep their id, new ones (from a split) name the section they were cut
 * from, and existing sections that are missing were merged into the one
 * that now covers them, unless the editor removed them on purpose: those
 * leave their area uncovered. A section the editor added over an area no
 * section covered names neither: it carries its type instead.
 *
 * Sections are positions on the master image, so saving only rewrites
 * boxes. No screenshot is taken again and no image is built here.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings        - minimum height, maximum sections
 * 2. apply()         - validate, then save everything in one transaction
 * 3. normalise()     - turn the raw list into typed rows
 * 4. validateRows()  - ids, order, bounds and heights
 * 5. mergeTargets()  - which kept row covers each removed section
 * 6. saveMoves()     - new boxes for kept sections
 * 7. saveSplits()    - create the new sections (split or added)
 * 8. saveMerges()    - drop the merged and removed boxes, delete empty sections
 * 8b. deleteSection() - delete one section on every device (section card)
 * 9. renumber()      - positions and slugs in page order
 * 10. log()          - one section_cut_edits row per change
 * ---------------------------------------------------------
 *
 * Used by: App\Filament\Resources\Pages\Pages\ReviewPage::saveCuts()
 *
 * @see resources/js/filament/cut-editor.js - builds the list it receives
 * @see App\Console\Commands\ReviewLessonsCommand - reads the log
 */

namespace App\Services\Review;

use App\Enums\Device;
use App\Enums\PageStatus;
use App\Exceptions\InvalidSectionCutsException;
use App\Models\Page;
use App\Models\Section;
use App\Models\SectionCutEdit;
use App\Models\SectionType;
use App\Models\User;
use App\Services\Station\CaptureLessons;
use App\Support\SlugAllocator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SectionCutService
{
    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    // A section shorter than this is a sliver, never a real section. The
    // editor in the browser uses the same number.
    public const MIN_HEIGHT = 20;

    // More than any real page has; it only stops a broken or hostile list.
    public const MAX_SECTIONS = 200;

    // ──────────────────────────────────────────────
    // 2. apply()
    // ──────────────────────────────────────────────
    /**
     * @param  array<mixed>  $rawRows  the list sent by the screen
     * @param  array<mixed>  $rawRemoved  ids the editor removed on purpose
     * @return array{moved: int, split: int, added: int, merged: int, removed: int}
     */
    public function apply(Page $page, Device $device, array $rawRows, ?User $editor, array $rawRemoved = []): array
    {
        // Approved and published pages already have images cut from their
        // boxes, so only pages in review can change (spec clarification 1).
        if ($page->status !== PageStatus::InReview) {
            throw new InvalidSectionCutsException('Cuts can only be changed while the page is in review. Unpublish it first.');
        }

        $capture = $page->capture($device);
        if ($capture === null) {
            throw new InvalidSectionCutsException("This page has no {$device->label()} screenshot.");
        }

        $rows = $this->normalise($rawRows);

        // Only sections of this page that exist on this device can be
        // named. Loading them through the page is what scopes the ids.
        $sections = $page->sections()->get()->keyBy('id');
        $onDevice = $sections->filter(fn (Section $section) => $section->box($device) !== null);

        $this->validateRows($rows, $onDevice, $capture->cssHeight());
        // Eloquent's only() and except() match model keys but return a list
        // keyed 0, 1, 2, so keyBy('id') puts the id keys back for has().
        $missing = $onDevice->except(array_filter(array_column($rows, 'id')))->keyBy('id');
        $deliberate = $this->removedIds($rawRemoved, $missing);
        $removed = $missing->only($deliberate)->keyBy('id');
        $merged = $missing->except($deliberate)->keyBy('id');
        $targets = $this->mergeTargets($merged, $rows, $device);

        $pageWidth = $capture->css_width;

        return DB::transaction(function () use ($page, $device, $rows, $onDevice, $merged, $removed, $targets, $pageWidth, $editor) {
            $moved = $this->saveMoves($page, $device, $rows, $onDevice, $editor);
            $created = $this->saveSplits($page, $device, $rows, $onDevice, $pageWidth, $editor);
            $this->saveMerges($page, $device, $merged, $targets, $editor);
            $this->saveRemovals($page, $device, $removed, $editor);
            $this->renumber($page);

            return ['moved' => $moved, ...$created, 'merged' => $merged->count(), 'removed' => $removed->count()];
        });
    }

    // ──────────────────────────────────────────────
    // 3. normalise()
    // ──────────────────────────────────────────────
    // The list comes from the browser, so every value is checked for type
    // before anything else looks at it.
    /**
     * @param  array<mixed>  $rawRows
     * @return list<array{id: int|null, split_from: int|null, type_id: int|null, top: int, bottom: int}>
     */
    private function normalise(array $rawRows): array
    {
        if ($rawRows === [] || count($rawRows) > self::MAX_SECTIONS || ! array_is_list($rawRows)) {
            throw new InvalidSectionCutsException('The list of sections is empty or too long.');
        }

        $integer = fn (mixed $value): ?int => is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : null;

        return array_map(function (mixed $row) use ($integer) {
            if (! is_array($row)) {
                throw new InvalidSectionCutsException('A section in the list is not readable.');
            }

            $top = $integer($row['top'] ?? null);
            $bottom = $integer($row['bottom'] ?? null);
            $id = isset($row['id']) ? $integer($row['id']) : null;
            $splitFrom = isset($row['split_from']) ? $integer($row['split_from']) : null;
            $typeId = isset($row['section_type_id']) ? $integer($row['section_type_id']) : null;

            // Exactly one of id (kept section), split_from (cut from a
            // section) or section_type_id (added over a gap).
            $named = count(array_filter([$id, $splitFrom, $typeId], fn (?int $value) => $value !== null));
            if ($top === null || $bottom === null || $named !== 1) {
                throw new InvalidSectionCutsException(array_key_exists('section_type_id', $row) && $named === 0
                    ? 'Pick a type for each added section.'
                    : 'A section in the list is not readable.');
            }

            return ['id' => $id, 'split_from' => $splitFrom, 'type_id' => $typeId, 'top' => $top, 'bottom' => $bottom];
        }, $rawRows);
    }

    // Removed ids must be sections of this device that are not in the list
    // any more. Anything else is a broken request, not a removal.
    /**
     * @param  array<mixed>  $rawRemoved
     * @param  Collection<int, Section>  $missing
     * @return list<int>
     */
    private function removedIds(array $rawRemoved, Collection $missing): array
    {
        $ids = [];
        foreach ($rawRemoved as $value) {
            $id = is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : null;
            if ($id === null || ! $missing->has($id)) {
                throw new InvalidSectionCutsException('A removed section is not a section of this page on this device.');
            }
            $ids[] = $id;
        }

        return array_values(array_unique($ids));
    }

    // ──────────────────────────────────────────────
    // 4. validateRows()
    // ──────────────────────────────────────────────
    /**
     * @param  list<array{id: int|null, split_from: int|null, type_id: int|null, top: int, bottom: int}>  $rows
     * @param  Collection<int, Section>  $onDevice
     */
    private function validateRows(array $rows, Collection $onDevice, int $pageHeight): void
    {
        $seen = [];
        $previousBottom = 0;
        $typeIds = array_filter(array_column($rows, 'type_id'));
        $knownTypes = SectionType::query()->whereKey($typeIds)->pluck('id')->flip();

        foreach ($rows as $index => $row) {
            $number = $index + 1;

            if ($row['type_id'] !== null) {
                if (! $knownTypes->has($row['type_id'])) {
                    throw new InvalidSectionCutsException("Section {$number} has a type that does not exist.");
                }
            } elseif (! $onDevice->has($row['id'] ?? $row['split_from'])) {
                throw new InvalidSectionCutsException("Section {$number} is not a section of this page on this device.");
            }
            if ($row['id'] !== null && isset($seen[$row['id']])) {
                throw new InvalidSectionCutsException("Section {$number} appears twice.");
            }
            if ($row['top'] < 0 || $row['bottom'] > $pageHeight) {
                throw new InvalidSectionCutsException("Section {$number} goes outside the screenshot.");
            }
            if ($row['bottom'] - $row['top'] < self::MIN_HEIGHT) {
                throw new InvalidSectionCutsException("Section {$number} is shorter than ".self::MIN_HEIGHT.' px.');
            }
            if ($row['top'] < $previousBottom) {
                throw new InvalidSectionCutsException("Section {$number} overlaps the section above it.");
            }

            if ($row['id'] !== null) {
                $seen[$row['id']] = true;
            }
            $previousBottom = $row['bottom'];
        }
    }

    // ──────────────────────────────────────────────
    // 5. mergeTargets()
    // ──────────────────────────────────────────────
    // A removed section was merged into whichever kept section now covers
    // its old middle. If none does, its content would belong to nobody, so
    // the save is refused.
    /**
     * @param  Collection<int, Section>  $removed
     * @param  list<array{id: int|null, split_from: int|null, type_id: int|null, top: int, bottom: int}>  $rows
     * @return array<int, int> removed section id => index of the covering row
     */
    private function mergeTargets(Collection $removed, array $rows, Device $device): array
    {
        $targets = [];

        foreach ($removed as $section) {
            $box = $this->boxOn($section, $device);
            $middle = $box['y'] + intdiv($box['height'], 2);
            $covering = array_key_first(array_filter($rows, fn (array $row) => $row['top'] <= $middle && $middle < $row['bottom']));

            if ($covering === null) {
                throw new InvalidSectionCutsException('A removed section is not inside any other section. Merge it into a neighbour instead.');
            }
            $targets[$section->id] = $covering;
        }

        return $targets;
    }

    // ──────────────────────────────────────────────
    // 6. saveMoves()
    // ──────────────────────────────────────────────
    // x and width stay as they were: every section spans the page width,
    // and only the lines between sections are edited.
    /**
     * @param  list<array{id: int|null, split_from: int|null, type_id: int|null, top: int, bottom: int}>  $rows
     * @param  Collection<int, Section>  $onDevice
     */
    private function saveMoves(Page $page, Device $device, array $rows, Collection $onDevice, ?User $editor): int
    {
        $moved = 0;

        foreach (array_filter($rows, fn (array $row) => $row['id'] !== null) as $row) {
            $section = $onDevice->get($row['id']);
            $before = $this->boxOn($section, $device);
            $after = [...$before, 'y' => $row['top'], 'height' => $row['bottom'] - $row['top']];

            if ($after === $before) {
                continue;
            }

            $section->boxes = [...$section->boxes, $device->value => $after];
            $section->save();
            $this->log($page, $editor, $device, SectionCutEdit::MOVE, $section, $before, $after);
            $moved++;
        }

        return $moved;
    }

    // ──────────────────────────────────────────────
    // 7. saveSplits()
    // ──────────────────────────────────────────────
    // A section cut from another copies only its type, marked unsure so the
    // editor checks it before approving. An added section spans the page
    // width with the type the editor picked, so it is not marked unsure.
    // Temporary position and slug: renumber() sets the real ones.
    /**
     * @param  list<array{id: int|null, split_from: int|null, type_id: int|null, top: int, bottom: int}>  $rows
     * @param  Collection<int, Section>  $onDevice
     * @return array{split: int, added: int}
     */
    private function saveSplits(Page $page, Device $device, array $rows, Collection $onDevice, int $pageWidth, ?User $editor): array
    {
        $counts = ['split' => 0, 'added' => 0];

        foreach (array_filter($rows, fn (array $row) => $row['id'] === null) as $index => $row) {
            $source = $row['split_from'] === null ? null : $onDevice->get($row['split_from']);
            $sourceBox = $source === null ? ['x' => 0, 'width' => max(1, $pageWidth)] : $this->boxOn($source, $device);
            $box = ['x' => $sourceBox['x'], 'y' => $row['top'], 'width' => $sourceBox['width'], 'height' => $row['bottom'] - $row['top']];

            $section = $page->sections()->create([
                'position' => self::MAX_SECTIONS + $index,
                'slug' => 'new-'.uniqid().'-'.$index,
                'section_type_id' => $source !== null ? $source->section_type_id : $row['type_id'],
                'boxes' => [$device->value => $box],
                'low_confidence_fields' => $source === null ? [] : ['section_type'],
                'is_hidden' => false,
            ]);

            $this->log($page, $editor, $device, $source === null ? SectionCutEdit::ADD : SectionCutEdit::SPLIT, $source ?? $section, null, $box, $section->id);
            $counts[$source === null ? 'added' : 'split']++;
        }

        return $counts;
    }

    // ──────────────────────────────────────────────
    // 8. saveMerges()
    // ──────────────────────────────────────────────
    // Edits are per device: the merged section loses its box here only.
    // When it has no box left anywhere, nothing would show it, so it goes.
    /**
     * @param  Collection<int, Section>  $removed
     * @param  array<int, int>  $targets
     */
    private function saveMerges(Page $page, Device $device, Collection $removed, array $targets, ?User $editor): void
    {
        // The kept sections on this device, sorted by top, are exactly the
        // rows in order (moves and splits are saved already), so a row's
        // index finds the section a removed one was merged into.
        $kept = $page->sections()->get()
            ->filter(fn (Section $section) => $section->box($device) !== null && ! $removed->has($section->id))
            ->sortBy(fn (Section $section) => ($this->boxOn($section, $device))['y'])
            ->values();

        foreach ($removed as $section) {
            $before = $this->boxOn($section, $device);
            $targetBox = $kept->get($targets[$section->id])?->box($device);

            $this->log($page, $editor, $device, SectionCutEdit::MERGE, $section, $before, $targetBox);

            $boxes = $section->boxes;
            unset($boxes[$device->value]);

            if ($boxes === []) {
                $section->delete();

                continue;
            }

            $section->boxes = $boxes;
            $section->save();
        }
    }

    // A removed section leaves its area uncovered on this device. Like a
    // merge, it is deleted once no device shows it.
    /** @param Collection<int, Section> $removed */
    private function saveRemovals(Page $page, Device $device, Collection $removed, ?User $editor): void
    {
        foreach ($removed as $section) {
            $this->log($page, $editor, $device, SectionCutEdit::REMOVE, $section, $this->boxOn($section, $device), null);

            $boxes = $section->boxes;
            unset($boxes[$device->value]);

            if ($boxes === []) {
                $section->delete();

                continue;
            }

            $section->boxes = $boxes;
            $section->save();
        }
    }

    // ──────────────────────────────────────────────
    // 8b. deleteSection()
    // ──────────────────────────────────────────────
    // "Delete section" on a card: gone on every device, one log row each,
    // and the rest renumbered. Rejecting keeps a section (hidden, with a
    // reason); deleting is for a block that is not a section at all.
    public function deleteSection(Page $page, int $sectionId, ?User $editor): void
    {
        if ($page->status !== PageStatus::InReview) {
            throw new InvalidSectionCutsException('Sections can only be deleted while the page is in review. Unpublish it first.');
        }

        $section = $page->sections()->whereKey($sectionId)->first()
            ?? throw new InvalidSectionCutsException('This section is not on this page any more.');

        DB::transaction(function () use ($page, $section, $editor) {
            foreach ($section->devices() as $device) {
                $this->log($page, $editor, $device, SectionCutEdit::REMOVE, $section, $this->boxOn($section, $device), null);
            }
            $section->delete();
            $this->renumber($page);
        });
    }

    // ──────────────────────────────────────────────
    // 9. renumber()
    // ──────────────────────────────────────────────
    // Sections are ordered by where they start, as a share of the page
    // height, on the first device each one has. Slugs are unique per page,
    // and so are positions, so both are cleared to temporary values first.
    private function renumber(Page $page): void
    {
        $heights = [];
        foreach ($page->captures()->get() as $capture) {
            $heights[$capture->device->value] = max(1, $capture->cssHeight());
        }

        $ordered = $page->sections()->with('sectionType')->get()
            ->sortBy([
                fn (Section $a, Section $b) => $this->startShare($a, $heights) <=> $this->startShare($b, $heights),
                fn (Section $a, Section $b) => $a->position <=> $b->position,
            ])
            ->values();

        $slugs = SlugAllocator::sequence(array_values($ordered->map(fn (Section $section) => $section->sectionType->slug)->all()));

        foreach ($ordered as $section) {
            Section::query()->whereKey($section->id)->update(['slug' => "renumber-{$section->id}", 'position' => 1_000_000 + $section->id]);
        }
        foreach ($ordered as $index => $section) {
            Section::query()->whereKey($section->id)->update(['position' => $index, 'slug' => $slugs[$index]]);
        }
    }

    /** @param array<string, int> $heights */
    private function startShare(Section $section, array $heights): float
    {
        $device = $section->devices()[0] ?? null;
        if ($device === null) {
            return 1.0;
        }

        return $this->boxOn($section, $device)['y'] / ($heights[$device->value] ?? 1);
    }

    // Every caller has already checked that the section is on this device;
    // a missing box here would be a bug, so it fails loudly.
    /** @return array{x: int, y: int, width: int, height: int} */
    private function boxOn(Section $section, Device $device): array
    {
        return $section->box($device) ?? throw new InvalidSectionCutsException("Section {$section->id} has no {$device->label()} box.");
    }

    // ──────────────────────────────────────────────
    // 10. log()
    // ──────────────────────────────────────────────
    // The heading is the one CaptureLessons compares, so these rows can
    // later teach the station the same way type corrections do.
    /**
     * @param  array<string, int>|null  $before
     * @param  array<string, int>|null  $after
     */
    private function log(Page $page, ?User $editor, Device $device, string $action, Section $section, ?array $before, ?array $after, ?int $sectionId = null): void
    {
        $edit = $page->cutEdits()->make([
            'section_id' => $sectionId ?? $section->id,
            'device' => $device->value,
            'action' => $action,
            'heading' => CaptureLessons::headingKey($section) ?: null,
            'box_before' => $before === null ? null : ['y' => $before['y'], 'height' => $before['height']],
            'box_after' => $after === null ? null : ['y' => $after['y'], 'height' => $after['height']],
        ]);
        $edit->user_id = $editor?->id;
        $edit->save();
    }
}
