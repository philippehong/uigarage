<?php

/**
 * SectionsFixOverlapsCommand
 *
 * One-off fix for pages in review captured before overlaps were cut
 * (PR 54): every pair of overlapping sections gets one line in the
 * nearest blank space. Devices an editor already cut by hand are left as
 * they are. Run with --dry-run first to see what would change.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. handle() - page by page, one failing page never stops the rest
 * ---------------------------------------------------------
 *
 * @see App\Services\Review\OverlapFixer - the rules
 */

namespace App\Console\Commands;

use App\Enums\PageStatus;
use App\Exceptions\InvalidSectionCutsException;
use App\Models\Page;
use App\Services\Review\OverlapFixer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sections:fix-overlaps {--page= : Only this page id} {--dry-run : Count the overlaps without changing anything}')]
#[Description('Cut overlapping sections on pages in review in the nearest blank space')]
class SectionsFixOverlapsCommand extends Command
{
    // ──────────────────────────────────────────────
    // 1. handle()
    // ──────────────────────────────────────────────
    public function handle(OverlapFixer $fixer): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $pages = 0;
        $pairs = 0;

        $query = Page::query()->with(['captures', 'website'])->where('status', PageStatus::InReview)->orderBy('id');
        if ($this->option('page') !== null) {
            $query->whereKey((int) $this->option('page'));
        }

        foreach ($query->get() as $page) {
            try {
                $moved = $fixer->fix($page, $dryRun);
            } catch (InvalidSectionCutsException $exception) {
                $this->warn("Page {$page->id}: {$exception->getMessage()}");

                continue;
            }

            if ($moved > 0) {
                $pages++;
                $pairs += $moved;
                $this->line("Page {$page->id} {$page->website->domain}{$page->path}: {$moved} overlap(s)");
            }
        }

        $this->info(($dryRun ? 'Would fix ' : 'Fixed ')."{$pairs} overlap(s) on {$pages} page(s).");

        return self::SUCCESS;
    }
}
