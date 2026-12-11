<?php

/**
 * SectionsFullWidthCommand
 *
 * One-off fix for sections captured before the full-width rule
 * (App\Support\SectionBoxes): widens every box to the page width, then
 * rebuilds the images of published pages it changed, so the public crops
 * match. Run with --dry-run first to see what would change.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. handle() - widen boxes page by page, then rebuild published images
 * ---------------------------------------------------------
 *
 * @see App\Console\Commands\RebuildPageImagesCommand - rebuilds the images
 */

namespace App\Console\Commands;

use App\Enums\PageStatus;
use App\Models\Page;
use App\Support\SectionBoxes;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sections:full-width {--dry-run : List the pages without changing anything}')]
#[Description('Make every section box span the full page width')]
class SectionsFullWidthCommand extends Command
{
    // ──────────────────────────────────────────────
    // 1. handle()
    // ──────────────────────────────────────────────
    // Only the box changes: top and height stay. A published page needs
    // new crops, so its images are rebuilt; other pages get theirs at
    // publish time.
    public function handle(): int
    {
        $changed = 0;
        $rebuild = [];

        Page::query()->with('sections')->orderBy('id')->each(function (Page $page) use (&$changed, &$rebuild) {
            $widths = SectionBoxes::widthsFor($page);
            $pageChanged = false;

            foreach ($page->sections as $section) {
                $boxes = (array) $section->boxes;
                if (SectionBoxes::isFullWidth($boxes, $widths)) {
                    continue;
                }

                $pageChanged = true;
                $changed++;
                if (! $this->option('dry-run')) {
                    $section->boxes = SectionBoxes::fullWidth($boxes, $widths);
                    $section->save();
                }
            }

            if ($pageChanged) {
                $this->line("Page {$page->id} {$page->path}");
                if ($page->status === PageStatus::Published) {
                    $rebuild[] = $page->id;
                }
            }
        });

        $this->info(($this->option('dry-run') ? 'Would widen ' : 'Widened ')."{$changed} section(s).");

        if (! $this->option('dry-run')) {
            foreach ($rebuild as $pageId) {
                $this->call('pages:rebuild-images', ['--page' => $pageId]);
            }
        }

        return self::SUCCESS;
    }
}
