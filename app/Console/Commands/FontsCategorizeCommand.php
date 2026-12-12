<?php

/**
 * FontsCategorizeCommand (`fonts:categorize`)
 *
 * Gives every stored font a category from the free rules (Google tags,
 * the font's name), and with --ai asks the AI about the ones left with
 * no category or only a CSS guess (spec 012, FR-006). Editor choices are
 * never touched. Safe to run again.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Signature - {--ai} {--chunk=40}
 * 2. handle()  - rules for all fonts, then the AI in chunks
 * ---------------------------------------------------------
 *
 * @see App\Services\Fonts\FontCategorizer
 */

namespace App\Console\Commands;

use App\Exceptions\AutofillException;
use App\Models\Font;
use App\Services\Autofill\CliModel;
use App\Services\Fonts\FontCategorizer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

// ──────────────────────────────────────────────
// 1. Signature
// ──────────────────────────────────────────────
#[Signature('fonts:categorize {--ai : Ask the AI about fonts the rules could not place} {--chunk=40 : Fonts per AI question}')]
#[Description('Give every font a category (sans serif, serif, slab, mono, script, display)')]
class FontsCategorizeCommand extends Command
{
    // ──────────────────────────────────────────────
    // 2. handle()
    // ──────────────────────────────────────────────
    public function handle(FontCategorizer $categorizer, CliModel $model): int
    {
        // The rules first: free, instant, and they settle most fonts.
        Font::query()->orderBy('id')->each(fn (Font $font) => $categorizer->categorize($font));

        if ($this->option('ai')) {
            if (! $model->isConfigured()) {
                $this->warn('No AI driver is set (UIGARAGE_AUTOFILL_DRIVER), so the AI step was skipped.');
            } else {
                $left = $categorizer->needsAi(Font::query()->orderBy('id')->get());
                foreach ($left->chunk(max(1, (int) $this->option('chunk'))) as $chunk) {
                    $question = $categorizer->aiRequest($chunk->values());
                    if ($question === null) {
                        continue;
                    }
                    try {
                        $changed = $categorizer->applyAiAnswer($model->complete($question['system'], $question['user'], $question['schema']));
                        $this->line("AI placed {$changed} font(s).");
                    } catch (AutofillException $e) {
                        Log::warning('fonts:categorize AI step failed', ['error' => $e->getMessage()]);
                        $this->warn('One AI question failed; those fonts keep their rule-based guess.');
                    }
                }
            }
        }

        $total = Font::query()->count();
        $placed = Font::query()->whereNotNull('category')->count();
        $this->info("{$placed} of {$total} fonts have a category.");
        foreach (Font::query()->selectRaw('category_source, count(*) as total')->groupBy('category_source')->pluck('total', 'category_source') as $source => $count) {
            $this->line('  '.($source ?: 'none').": {$count}");
        }

        return self::SUCCESS;
    }
}
