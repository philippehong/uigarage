<?php

/**
 * ReviewLessonsCommand
 *
 * `php artisan review:lessons {--output=}` turns what editors corrected in
 * review into a lessons file for the tagger (spec 004): every rejected
 * section with its reason, and every section type the editor changed
 * ("Features grid" was really "Product showcase"). The heuristic rules in
 * station/lib/sections.mjs, and later the AI tagger prompt, are improved
 * from this file.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Signature    - optional --output path
 * 2. handle()     - collect, write, summarise
 * 3. rejections() - rejected sections with their reasons
 * 4. corrections()- AI type -> editor type, with counts and examples
 * 4b. cutFixes()  - cut lines editors moved, added or removed (spec 007)
 * 5. markdown()   - the lessons file
 * ---------------------------------------------------------
 *
 * @see App\Services\Review\PageReviewService - where reasons are saved
 */

namespace App\Console\Commands;

use App\Models\Section;
use App\Models\SectionCutEdit;
use App\Models\SectionType;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;

#[Signature('review:lessons {--output= : Where to write the markdown (default storage/app/review-lessons.md)}')]
#[Description('Write the lessons learned from section rejections and type corrections')]
class ReviewLessonsCommand extends Command
{
    // ──────────────────────────────────────────────
    // 2. handle()
    // ──────────────────────────────────────────────
    public function handle(): int
    {
        $rejections = $this->rejections();
        $corrections = $this->corrections();
        $cutFixes = $this->cutFixes();
        $path = (string) ($this->option('output') ?: storage_path('app/review-lessons.md'));

        File::ensureDirectoryExists(dirname($path));
        File::put($path, $this->markdown($rejections, $corrections).$this->cutFixesMarkdown($cutFixes));

        $this->components->info("Wrote {$rejections->count()} rejections, {$corrections->count()} type corrections and {$cutFixes->count()} cut fixes to {$path}");

        return self::SUCCESS;
    }

    // ──────────────────────────────────────────────
    // 3. rejections()
    // ──────────────────────────────────────────────
    // The "guessed" type is what the tagger said: the AI value kept in
    // ai_suggestions when the editor also changed the type, else the type.
    /** @return Collection<int, array{site: string, path: string, position: int, guessed: string, reason: string}> */
    private function rejections(): Collection
    {
        $names = SectionType::query()->pluck('name', 'id');

        return Section::query()
            ->with(['page.website', 'sectionType'])
            ->where('is_hidden', true)
            ->whereNotNull('rejection_reason')
            ->orderBy('page_id')
            ->orderBy('position')
            ->get()
            ->map(fn (Section $section) => [
                'site' => $section->page->website->name,
                'path' => $section->page->path,
                'position' => $section->position,
                'guessed' => (string) ($names[$section->ai_suggestions['section_type_id'] ?? $section->section_type_id] ?? $section->sectionType->name),
                'reason' => (string) $section->rejection_reason,
            ]);
    }

    // ──────────────────────────────────────────────
    // 4. corrections()
    // ──────────────────────────────────────────────
    // ai_suggestions.section_type_id only exists when an editor changed the
    // type, so every row here is a wrong guess. Grouped, most common first.
    /** @return Collection<int, array{from: string, to: string, count: int, examples: array<int, string>}> */
    private function corrections(): Collection
    {
        $names = SectionType::query()->pluck('name', 'id');

        return Section::query()
            ->with('page.website')
            ->whereNotNull('ai_suggestions')
            ->get()
            ->filter(fn (Section $section) => isset($section->ai_suggestions['section_type_id'])
                && (int) $section->ai_suggestions['section_type_id'] !== $section->section_type_id)
            ->groupBy(fn (Section $section) => $section->ai_suggestions['section_type_id'].'>'.$section->section_type_id)
            ->map(fn (Collection $group) => [
                'from' => (string) ($names[(int) $group->first()->ai_suggestions['section_type_id']] ?? 'Unknown'),
                'to' => (string) ($names[$group->first()->section_type_id] ?? 'Unknown'),
                'count' => $group->count(),
                'examples' => $group->take(3)->map(fn (Section $section) => "{$section->page->website->name} {$section->page->path} #{$section->position}")->values()->all(),
            ])
            ->sortByDesc('count')
            ->values();
    }

    // ──────────────────────────────────────────────
    // 4b. cutFixes()
    // ──────────────────────────────────────────────
    // Newest first, capped, so the file stays readable after months of
    // review. The totals line below counts all of them.
    public const CUT_FIX_LINES = 200;

    /** @return Collection<int, SectionCutEdit> */
    private function cutFixes(): Collection
    {
        // The fix log also holds type and reject fixes since spec 008; those
        // are reported by corrections() and rejections() above.
        return SectionCutEdit::query()->whereIn('action', SectionCutEdit::CUT_ACTIONS)->with('page.website')->latest()->orderByDesc('id')->get();
    }

    /** @param Collection<int, SectionCutEdit> $fixes */
    private function cutFixesMarkdown(Collection $fixes): string
    {
        $counts = $fixes->countBy('action');
        $lines = [
            '',
            '## Cut fixes',
            '',
            "Moved {$counts->get(SectionCutEdit::MOVE, 0)}, split {$counts->get(SectionCutEdit::SPLIT, 0)}, merged {$counts->get(SectionCutEdit::MERGE, 0)}, added {$counts->get(SectionCutEdit::ADD, 0)}, removed {$counts->get(SectionCutEdit::REMOVE, 0)}.",
            '',
        ];

        if ($fixes->isEmpty()) {
            $lines[] = '_None yet._';
        }

        // Spec 008: how many type and reject fixes the AI type check and
        // PageMemory can learn from.
        $tagFixes = SectionCutEdit::query()->whereNotIn('action', SectionCutEdit::CUT_ACTIONS)->get()->countBy('action');
        $lines[] = "Fix log also holds {$tagFixes->get(SectionCutEdit::RETYPE, 0)} type changes, {$tagFixes->get(SectionCutEdit::REJECT, 0)} rejections and {$tagFixes->get(SectionCutEdit::RESTORE, 0)} restores.";
        $lines[] = '';

        foreach ($fixes->take(self::CUT_FIX_LINES) as $fix) {
            $where = "{$fix->page->website->name} {$fix->page->path} {$fix->device}";
            $heading = $fix->heading ? " \"{$fix->heading}\"" : '';
            $lines[] = match ($fix->action) {
                SectionCutEdit::MOVE => sprintf('- %s: moved the top of section%s by %+d px, its bottom by %+d px.', $where, $heading,
                    ($fix->box_after['y'] ?? 0) - ($fix->box_before['y'] ?? 0),
                    (($fix->box_after['y'] ?? 0) + ($fix->box_after['height'] ?? 0)) - (($fix->box_before['y'] ?? 0) + ($fix->box_before['height'] ?? 0))),
                SectionCutEdit::SPLIT => "- {$where}: split section{$heading} at {$fix->box_after['y']} px, it was two sections.",
                SectionCutEdit::REMOVE => "- {$where}: removed section{$heading} at ".($fix->box_before['y'] ?? 0).' px, it was not a section.',
                SectionCutEdit::ADD => "- {$where}: added a missed section at {$fix->box_after['y']} px, {$fix->box_after['height']} px tall. No section covered it.",
                default => "- {$where}: merged section{$heading} into the one above, it was not a section of its own.",
            };
        }

        return implode("\n", $lines)."\n";
    }

    // ──────────────────────────────────────────────
    // 5. markdown()
    // ──────────────────────────────────────────────
    /**
     * @param  Collection<int, array{site: string, path: string, position: int, guessed: string, reason: string}>  $rejections
     * @param  Collection<int, array{from: string, to: string, count: int, examples: array<int, string>}>  $corrections
     */
    private function markdown(Collection $rejections, Collection $corrections): string
    {
        $lines = [
            '# Tagging lessons from review',
            '',
            'Generated by `php artisan review:lessons` on '.now()->toDateString().'. Do not edit by hand: run the command again.',
            '',
            '## Section type corrections',
            '',
        ];

        if ($corrections->isEmpty()) {
            $lines[] = '_None yet._';
        }
        foreach ($corrections as $correction) {
            $lines[] = "- Guessed **{$correction['from']}**, editor chose **{$correction['to']}** ({$correction['count']}x). For example: ".implode('; ', $correction['examples']).'.';
        }

        $lines[] = '';
        $lines[] = '## Rejected sections';
        $lines[] = '';

        if ($rejections->isEmpty()) {
            $lines[] = '_None yet._';
        }
        foreach ($rejections as $rejection) {
            $reason = str_replace(["\r", "\n"], ' ', $rejection['reason']);
            $lines[] = "- {$rejection['site']} {$rejection['path']} #{$rejection['position']}, guessed **{$rejection['guessed']}**: {$reason}";
        }

        return implode("\n", $lines)."\n";
    }
}
