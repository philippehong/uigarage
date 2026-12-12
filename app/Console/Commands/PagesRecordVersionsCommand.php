<?php

/**
 * PagesRecordVersionsCommand
 *
 * `php artisan pages:record-versions` saves a first version for every
 * page published before spec 010. Safe to run again: a page whose
 * pictures already have a version is left as it is.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Signature - optional --dry-run
 * 2. handle()  - one version per published page without one
 * ---------------------------------------------------------
 *
 * @see App\Services\Versions\PageVersions
 */

namespace App\Console\Commands;

use App\Models\Page;
use App\Services\Versions\PageVersions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

// ──────────────────────────────────────────────
// 1. Signature
// ──────────────────────────────────────────────
#[Signature('pages:record-versions {--dry-run : Count the pages without saving anything}')]
#[Description('Save a first version for published pages that have none')]
class PagesRecordVersionsCommand extends Command
{
    // ──────────────────────────────────────────────
    // 2. handle()
    // ──────────────────────────────────────────────
    public function handle(PageVersions $versions): int
    {
        $pages = Page::query()->whereNotNull('published_at')->whereDoesntHave('versions')->with(['captures', 'sections'])->get();

        if (! $this->option('dry-run')) {
            $pages->each(fn (Page $page) => $versions->record($page));
        }

        $this->components->info(($this->option('dry-run') ? 'Would save' : 'Saved')." a first version for {$pages->count()} published page(s).");

        return self::SUCCESS;
    }
}
