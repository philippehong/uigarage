<?php

/**
 * RebuildPageImagesCommand
 *
 * `php artisan pages:rebuild-images {--page=}` builds the page tiles and
 * card for pages that were published before spec 002 added them, or
 * rebuilds them after an image change. It never changes a page's status.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Signature - optional --page id
 * 2. handle()  - published pages only, one at a time, errors reported
 * ---------------------------------------------------------
 *
 * @see App\Services\Publishing\PageImageBuilder
 */

namespace App\Console\Commands;

use App\Exceptions\PublishImagesException;
use App\Models\Page;
use App\Services\Publishing\PageImageBuilder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('pages:rebuild-images {--page= : Only this page id}')]
#[Description('Build page tiles and the card image for published pages')]
class RebuildPageImagesCommand extends Command
{
    // ──────────────────────────────────────────────
    // 2. handle()
    // ──────────────────────────────────────────────
    // Only published pages: an approved page gets its images from the
    // publish job, and nothing here may publish (constitution VI). One
    // failing page is reported and the rest still run.
    public function handle(PageImageBuilder $builder): int
    {
        $failed = 0;
        $done = 0;

        Page::query()
            ->published()
            ->when($this->option('page'), fn ($query, $id) => $query->whereKey((int) $id))
            ->with('captures')
            ->chunkById(50, function ($pages) use ($builder, &$failed, &$done) {
                foreach ($pages as $page) {
                    try {
                        $page->images = $builder->build($page);
                        $page->save();
                        $done++;
                    } catch (PublishImagesException $e) {
                        $failed++;
                        Log::warning('pages:rebuild-images failed for a page', ['page_id' => $page->id, 'error' => $e->getMessage()]);
                        $this->components->error("Page {$page->id}: {$e->getMessage()}");
                    }
                }
            });

        $this->components->info("Rebuilt images for {$done} page(s), {$failed} failed.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
