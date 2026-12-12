<?php

/**
 * RebuildPageImagesCommand
 *
 * `php artisan pages:rebuild-images {--page=}` rebuilds the public images
 * of published pages: the page tiles and card (spec 002) and the section
 * images (Copy prompt). Run it after an image change, such as the switch
 * from watermarks to a footer bar (spec 004). Paths are id-based, so the
 * files are overwritten in place. It never changes a page's status.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Signature - optional --page id
 * 2. handle()  - published pages only, one at a time, errors reported
 * ---------------------------------------------------------
 *
 * @see App\Services\Publishing\PageImageBuilder
 * @see App\Services\Publishing\SectionImageBuilder
 */

namespace App\Console\Commands;

use App\Exceptions\PublishImagesException;
use App\Models\Page;
use App\Services\Publishing\PageImageBuilder;
use App\Services\Publishing\SectionImageBuilder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('pages:rebuild-images {--page= : Only this page id}')]
#[Description('Rebuild page tiles, card and section images for published pages')]
class RebuildPageImagesCommand extends Command
{
    // ──────────────────────────────────────────────
    // 2. handle()
    // ──────────────────────────────────────────────
    // Only published pages: an approved page gets its images from the
    // publish job, and nothing here may publish (constitution VI). One
    // failing page is reported and the rest still run.
    public function handle(PageImageBuilder $builder, SectionImageBuilder $sectionImages): int
    {
        $failed = 0;
        $done = 0;

        Page::query()
            ->published()
            ->when($this->option('page'), fn ($query, $id) => $query->whereKey((int) $id))
            ->with(['captures', 'sections'])
            ->chunkById(50, function ($pages) use ($builder, $sectionImages, &$failed, &$done) {
                foreach ($pages as $page) {
                    try {
                        $page->images = $builder->build($page);
                        $page->save();

                        // Only sections that are public get images, as in
                        // PublishPageJob.
                        $images = $sectionImages->build($page);
                        foreach ($page->sections as $section) {
                            if (! $section->is_hidden && isset($images[$section->id])) {
                                $section->images = $images[$section->id];
                                $section->save();
                            }
                        }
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
