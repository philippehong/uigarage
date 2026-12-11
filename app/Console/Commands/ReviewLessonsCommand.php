<?php

/**
 * ReviewLessonsCommand
 *
 * `php artisan review:lessons` writes what editors rejected or corrected
 * during review as one markdown report (spec 004, US2). Claude reads it,
 * turns repeat mistakes into lessons in .ai/rules/lessons-apis.md and
 * fixes the capture script.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. handle()          - build the report, write it, print the path
 * 2. rejectionGroups() - rejected sections grouped by reason
 * 3. typeCorrections() - "guessed X, editor chose Y" counts
 * 4. exampleLine()     - one rejected section as a bullet
 * ---------------------------------------------------------
 *
 * @see App\Enums\SectionRejectionReason - reasons and hints
 */

namespace App\Console\Commands;

use App\Enums\SectionRejectionReason;
use App\Models\Section;
use App\Models\SectionType;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

#[Signature('review:lessons {--days=0 : Only reviews from the last N days (0 = all)} {--path= : Where to write the report}')]
#[Description('Write a report of rejected sections and type corrections, for capture lessons')]
class ReviewLessonsCommand extends Command
{
    // ──────────────────────────────────────────────
    // 1. handle()
    // ──────────────────────────────────────────────
    public function handle(): int
    {
        $days = (int) $this->option('days');
        $path = (string) ($this->option('path') ?: storage_path('app/review-lessons.md'));

        $rejected = Section::query()
            ->whereNotNull('rejected_at')
            ->whereNotNull('rejection_reason')
            ->when($days > 0, fn ($query) => $query->where('rejected_at', '>=', now()->subDays($days)))
            ->with(['page.website', 'sectionType'])
            ->orderBy('rejected_at')
            ->get();

        $lines = [
            '# Review lessons',
            '',
            'Generated '.now()->toDateTimeString().($days > 0 ? ", last {$days} days" : '').'.',
            '',
            '## Rejected sections ('.$rejected->count().')',
            '',
            ...$this->rejectionGroups($rejected),
            '## Section type corrections',
            '',
            ...$this->typeCorrections($days),
        ];

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        file_put_contents($path, implode("\n", $lines)."\n");

        $this->components->info("Wrote {$path}: {$rejected->count()} rejected section(s).");

        return self::SUCCESS;
    }

    // ──────────────────────────────────────────────
    // 2. rejectionGroups()
    // ──────────────────────────────────────────────
    // Biggest group first: that is the mistake worth fixing first. Ten
    // examples per group are enough to see the pattern.
    /**
     * @param  Collection<int, Section>  $rejected
     * @return list<string>
     */
    private function rejectionGroups(Collection $rejected): array
    {
        if ($rejected->isEmpty()) {
            return ['No rejected sections yet.', ''];
        }

        $lines = [];
        $groups = $rejected->groupBy(fn (Section $section) => $section->rejection_reason->value)
            ->sortByDesc(fn ($group) => $group->count());

        foreach ($groups as $value => $sections) {
            $reason = SectionRejectionReason::from((string) $value);
            $lines[] = "### {$reason->label()} ({$sections->count()})";
            $lines[] = '';
            $lines[] = "Where to look: {$reason->hint()}";
            $lines[] = '';
            foreach ($sections->take(10) as $section) {
                $lines[] = $this->exampleLine($section);
            }
            $lines[] = '';
        }

        return $lines;
    }

    // ──────────────────────────────────────────────
    // 3. typeCorrections()
    // ──────────────────────────────────────────────
    // ai_suggestions keeps the station's first guess when an editor changes
    // the type, so guess vs final shows what classifyBlock() gets wrong.
    /** @return list<string> */
    private function typeCorrections(int $days): array
    {
        $names = SectionType::query()->pluck('name', 'id');
        $counts = [];

        Section::query()
            ->whereNotNull('ai_suggestions')
            ->when($days > 0, fn ($query) => $query->where('updated_at', '>=', now()->subDays($days)))
            ->select(['id', 'section_type_id', 'ai_suggestions'])
            ->chunkById(500, function ($sections) use (&$counts, $names) {
                foreach ($sections as $section) {
                    $guess = $section->ai_suggestions['section_type_id'] ?? null;
                    if ($guess === null || (int) $guess === $section->section_type_id) {
                        continue;
                    }
                    $key = ($names[(int) $guess] ?? "#{$guess}").' -> '.($names[$section->section_type_id] ?? "#{$section->section_type_id}");
                    $counts[$key] = ($counts[$key] ?? 0) + 1;
                }
            });

        if ($counts === []) {
            return ['No type corrections yet.', ''];
        }

        arsort($counts);
        $lines = ['Guessed -> chosen by the editor:', ''];
        foreach ($counts as $pair => $count) {
            $lines[] = "- {$pair}: {$count}";
        }
        $lines[] = '';

        return $lines;
    }

    // ──────────────────────────────────────────────
    // 4. exampleLine()
    // ──────────────────────────────────────────────
    // The desktop box size helps spot cuts that are too thin or too tall.
    private function exampleLine(Section $section): string
    {
        $page = $section->page;
        $box = $section->boxes['desktop'] ?? (array_values($section->boxes)[0] ?? null);
        $size = $box ? "{$box['width']}x{$box['height']} at y={$box['y']}" : 'no box';
        $note = $section->rejection_note ? " Note: \"{$section->rejection_note}\"" : '';

        return "- {$page->website->domain}{$page->path} section {$section->position} ({$section->sectionType->name}, {$size}).{$note}";
    }
}
