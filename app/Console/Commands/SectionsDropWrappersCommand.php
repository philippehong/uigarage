<?php

/**
 * SectionsDropWrappersCommand
 *
 * One-off clean-up for pages in review captured before the station
 * dropped wrapper blocks: a section that only holds other sections is
 * deleted, the sections inside stay. Pages an editor cut by hand are left
 * as they are. Run with --dry-run first to see what would change.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. handle() - page by page, prints each page with wrappers
 * ---------------------------------------------------------
 *
 * @see App\Services\Review\WrapperFixer - the rule
 */

namespace App\Console\Commands;

use App\Enums\PageStatus;
use App\Models\Page;
use App\Services\Review\WrapperFixer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sections:drop-wrappers {--page= : Only this page id} {--dry-run : List the wrappers without deleting anything}')]
#[Description('Delete sections that only wrap other sections, on pages in review')]
class SectionsDropWrappersCommand extends Command
{
    // ──────────────────────────────────────────────
    // 1. handle()
    // ──────────────────────────────────────────────
    public function handle(WrapperFixer $fixer): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $pages = 0;
        $removed = 0;

        $query = Page::query()->with('website')->where('status', PageStatus::InReview)->orderBy('id');
        if ($this->option('page') !== null) {
            $query->whereKey((int) $this->option('page'));
        }

        foreach ($query->get() as $page) {
            $count = $fixer->fix($page, $dryRun);
            if ($count > 0) {
                $pages++;
                $removed += $count;
                $this->line("Page {$page->id} {$page->website->domain}{$page->path}: {$count} wrapper(s)");
            }
        }

        $this->info(($dryRun ? 'Would remove ' : 'Removed ')."{$removed} wrapper section(s) on {$pages} page(s).");

        return self::SUCCESS;
    }
}
