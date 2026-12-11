<?php

/**
 * FontsBackfillCommand (`fonts:backfill`)
 *
 * Fills fonts for pages captured before spec 006 from their stored
 * section layout trees. The source stays "unknown" until the page is
 * captured again (the station sees where the files come from).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Signature    - {--page=} for one page, {--all} to redo pages that have fonts
 * 2. handle()     - pages without fonts, in chunks
 * ---------------------------------------------------------
 *
 * @see App\Services\Fonts\PageFonts::fromSections()
 */

namespace App\Console\Commands;

use App\Models\Page;
use App\Services\Fonts\PageFonts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

// ──────────────────────────────────────────────
// 1. Signature
// ──────────────────────────────────────────────
#[Signature('fonts:backfill {--page= : Only this page id} {--all : Also redo pages that already have fonts}')]
#[Description('Fill page fonts from stored section data (pages captured before fonts were recorded)')]
class FontsBackfillCommand extends Command
{
    // ──────────────────────────────────────────────
    // 2. handle()
    // ──────────────────────────────────────────────
    // By default a page that already has fonts is skipped, so a page the
    // station already described (with real sources) is never downgraded.
    public function handle(PageFonts $fonts): int
    {
        $query = Page::query()->with('sections');

        if ($this->option('page')) {
            $query->whereKey((int) $this->option('page'));
        } elseif (! $this->option('all')) {
            $query->whereDoesntHave('fonts');
        }

        $done = 0;
        $query->chunkById(100, function (Collection $pages) use ($fonts, &$done) {
            foreach ($pages as $page) {
                /** @var Page $page */
                $fonts->save($page, $fonts->fromSections($page->sections));
                $done++;
            }
        });

        $this->info("Fonts filled for {$done} page(s).");

        return self::SUCCESS;
    }
}
