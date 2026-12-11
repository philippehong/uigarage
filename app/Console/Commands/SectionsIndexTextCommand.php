<?php

/**
 * SectionsIndexTextCommand
 *
 * Fills sections.search_text for text search (spec 006, US3). New and
 * edited sections fill it themselves when saved (Section::booted()); run
 * this once after the migration, and again after changing SectionText.
 * Words come from what is already stored (copy, layout tree), so no page
 * is captured again.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. handle() - rebuild search_text in chunks, write only what changed
 * ---------------------------------------------------------
 *
 * @see App\Support\SectionText - builds the text
 */

namespace App\Console\Commands;

use App\Models\Section;
use App\Support\SectionText;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

#[Signature('sections:index-text {--missing : Only sections that have no search text yet}')]
#[Description('Build the search text of every section from its stored words')]
class SectionsIndexTextCommand extends Command
{
    // ──────────────────────────────────────────────
    // 1. handle()
    // ──────────────────────────────────────────────
    // A query update writes the column without touching updated_at, so
    // the review queue's "last edited" times stay true.
    public function handle(): int
    {
        $updated = 0;
        $query = Section::query()->orderBy('id');

        if ($this->option('missing')) {
            $query->whereNull('search_text');
        }

        $query->chunkById(200, function (Collection $sections) use (&$updated) {
            /** @var Section $section */
            foreach ($sections as $section) {
                $text = SectionText::build($section);

                if ($text !== $section->search_text) {
                    Section::query()->whereKey($section->id)->update(['search_text' => $text]);
                    $updated++;
                }
            }
        });

        $this->info("Indexed the text of {$updated} section(s).");

        return self::SUCCESS;
    }
}
