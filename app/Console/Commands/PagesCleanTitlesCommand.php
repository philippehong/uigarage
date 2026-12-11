<?php

/**
 * PagesCleanTitlesCommand
 *
 * One-off fix for pages captured before our own page names: their title
 * still holds the site's HTML title ("GitHub Features · GitHub"). This
 * moves it to original_title and sets the default name ("GitHub
 * Features"). Pages that already have an original_title were handled
 * before, so a second run changes nothing. Run with --dry-run first.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. handle() - list or rename every page without an original title
 * ---------------------------------------------------------
 *
 * @see App\Support\PageTitle - how the name is built
 */

namespace App\Console\Commands;

use App\Models\Page;
use App\Support\PageTitle;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('pages:clean-titles {--dry-run : Show the new names without saving}')]
#[Description('Name pages "GitHub Pricing" and keep the site title as original_title')]
class PagesCleanTitlesCommand extends Command
{
    // ──────────────────────────────────────────────
    // 1. handle()
    // ──────────────────────────────────────────────
    // Images are not rebuilt: the name is not drawn on any image.
    public function handle(): int
    {
        $rows = [];

        Page::query()->whereNull('original_title')->with(['website', 'pageType'])->orderBy('id')
            ->each(function (Page $page) use (&$rows) {
                $name = PageTitle::for($page);
                $rows[] = [$page->id, (string) $page->title, $name];

                if (! $this->option('dry-run')) {
                    $page->original_title = $page->title;
                    $page->title = $name;
                    $page->save();
                }
            });

        if ($rows !== []) {
            $this->table(['Page', 'Old title', 'New name'], $rows);
        }
        $this->info(($this->option('dry-run') ? 'Would rename ' : 'Renamed ').count($rows).' page(s).');

        return self::SUCCESS;
    }
}
