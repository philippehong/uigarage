<?php

/**
 * FixExamples
 *
 * Picks the editor's past type fixes that look most like a new block, to
 * show the AI as examples ("a block like this was a Navbar, not a Hero").
 * Spec 008, story 3. No embeddings: a plain score on the context the fix
 * log stored (ReviewFixLog::context()).
 *
 * Score, higher is closer:
 * - the station guessed the same type the fix started from: +3
 * - shared words in headings, headline and buttons: up to +4 (Jaccard)
 * - same landmark tag (header, footer, nav...): +1
 * - same place on the page (top 10%, bottom 15%, or middle): +1
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings  - how many fixes are read and shown
 * 2. closest() - the best examples for a list of blocks
 * 3. score()   - one fix against one block
 * 4. words()   - the word set compared
 * 5. place()   - top, middle or bottom
 * ---------------------------------------------------------
 *
 * Used by: App\Services\Learning\SectionTypeChecker
 */

namespace App\Services\Learning;

use App\Models\SectionCutEdit;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class FixExamples
{
    // ──────────────────────────────────────────────
    // 1. Settings
    // ──────────────────────────────────────────────
    // The newest type fixes only: old ones may reflect rules since fixed.
    public const READ = 500;

    // Philippe's pick: 5 to 10 examples per prompt.
    public const SHOW = 8;

    // ──────────────────────────────────────────────
    // 2. closest()
    // ──────────────────────────────────────────────
    // The best match for each block first, then the next best overall,
    // so every block gets at least one example when one exists. The same
    // heading fixed twice is shown once.
    /**
     * @param  list<array<string, mixed>>  $blocks  contexts, as ReviewFixLog::context() builds them
     * @return list<array{block: array<string, mixed>, was: string, is: string}>
     */
    public function closest(array $blocks, int $limit = self::SHOW): array
    {
        $fixes = SectionCutEdit::query()
            ->where('action', SectionCutEdit::RETYPE)
            ->whereNotNull('type_before')
            ->whereNotNull('type_after')
            ->latest('id')
            ->limit(self::READ)
            ->get()
            ->unique(fn (SectionCutEdit $fix) => ($fix->heading ?? 'fix-'.$fix->id).'>'.$fix->type_after);

        if ($fixes->isEmpty() || $blocks === []) {
            return [];
        }

        /** @var Collection<int, array{fix: SectionCutEdit, score: float}> $ranked */
        $ranked = collect();
        $picked = [];
        foreach ($blocks as $block) {
            $scores = $fixes->map(fn (SectionCutEdit $fix) => ['fix' => $fix, 'score' => $this->score($fix, $block)])
                ->filter(fn (array $row) => $row['score'] > 0)
                ->sortByDesc('score')
                ->values();

            $best = $scores->first();
            if ($best !== null) {
                $picked[$best['fix']->id] = $best;
            }
            $ranked = $ranked->concat($scores);
        }

        foreach ($ranked->sortByDesc('score') as $row) {
            if (count($picked) >= $limit) {
                break;
            }
            $picked[$row['fix']->id] ??= $row;
        }

        return array_values(collect($picked)
            ->sortByDesc('score')
            ->take($limit)
            ->map(fn (array $row) => [
                'block' => array_intersect_key($row['fix']->context ?? [], array_flip(['headings', 'headline', 'buttons', 'landmark', 'position', 'sections', 'top_share', 'height_share'])),
                'was' => (string) $row['fix']->type_before,
                'is' => (string) $row['fix']->type_after,
            ])
            ->all());
    }

    // ──────────────────────────────────────────────
    // 3. score()
    // ──────────────────────────────────────────────
    /** @param array<string, mixed> $block */
    public function score(SectionCutEdit $fix, array $block): float
    {
        $context = $fix->context ?? [];
        $score = 0.0;

        if (($block['type'] ?? null) !== null && $fix->type_before === $block['type']) {
            $score += 3;
        }

        $a = $this->words($context);
        $b = $this->words($block);
        if ($a !== [] && $b !== []) {
            $score += 4 * count(array_intersect($a, $b)) / count(array_unique([...$a, ...$b]));
        }

        $landmark = $block['landmark'] ?? null;
        if (is_string($landmark) && $landmark !== 'div' && ($context['landmark'] ?? null) === $landmark) {
            $score += 1;
        }

        if ($this->place($context) !== null && $this->place($context) === $this->place($block)) {
            $score += 1;
        }

        return round($score, 3);
    }

    // ──────────────────────────────────────────────
    // 4. words()
    // ──────────────────────────────────────────────
    // Words of 3 letters or more: "the", "to" and digits add noise.
    /**
     * @param  array<string, mixed>  $context
     * @return list<string>
     */
    private function words(array $context): array
    {
        $text = implode(' ', [
            ...array_filter((array) ($context['headings'] ?? []), 'is_string'),
            is_string($context['headline'] ?? null) ? $context['headline'] : '',
            ...array_filter((array) ($context['buttons'] ?? []), 'is_string'),
        ]);

        return array_values(array_unique(array_filter(
            preg_split('/[^\p{L}]+/u', Str::lower($text)) ?: [],
            fn (string $word) => mb_strlen($word) >= 3,
        )));
    }

    // ──────────────────────────────────────────────
    // 5. place()
    // ──────────────────────────────────────────────
    /** @param array<string, mixed> $context */
    private function place(array $context): ?string
    {
        $top = $context['top_share'] ?? null;
        if (! is_numeric($top)) {
            return null;
        }

        return match (true) {
            $top < 0.1 => 'top',
            $top > 0.85 => 'bottom',
            default => 'middle',
        };
    }
}
