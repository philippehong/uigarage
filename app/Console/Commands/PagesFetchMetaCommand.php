<?php

/**
 * PagesFetchMetaCommand
 *
 * `php artisan pages:fetch-meta` reads the meta description and Open Graph
 * tags of pages captured before the station sent them (spec 006 backfill),
 * fills a missing page type from the rules, and copies each OG image.
 * New captures get all of this from the station.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. handle() - pick pages, read each, copy its OG image, report counts
 * ---------------------------------------------------------
 *
 * @see App\Services\PageMeta\PageMetaFetcher
 * @see App\Services\PageMeta\OgImageFetcher
 */

namespace App\Console\Commands;

use App\Enums\PageStatus;
use App\Exceptions\PageMetaException;
use App\Models\Page;
use App\Services\PageMeta\OgImageFetcher;
use App\Services\PageMeta\PageMetaFetcher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('pages:fetch-meta {--website= : Only pages of this website id} {--all : Read pages that already have meta again}')]
#[Description('Read meta and Open Graph tags of captured pages, and copy their OG images')]
class PagesFetchMetaCommand extends Command
{
    // ──────────────────────────────────────────────
    // 1. handle()
    // ──────────────────────────────────────────────
    // Pages in review, approved or live only: the others have no capture.
    // The OG image is copied right here, not queued, so one run is enough.
    public function handle(PageMetaFetcher $meta, OgImageFetcher $images): int
    {
        $read = 0;
        $unreadable = 0;
        $failed = 0;

        Page::query()
            ->whereIn('status', [PageStatus::InReview, PageStatus::Approved, PageStatus::Published])
            ->when($this->option('website'), fn ($query, $id) => $query->where('website_id', (int) $id))
            ->when(! $this->option('all'), fn ($query) => $query->whereNull('meta_checked_at'))
            ->orderBy('id')
            ->each(function (Page $page) use ($meta, $images, &$read, &$unreadable, &$failed) {
                try {
                    if (! $meta->fetch($page)) {
                        $unreadable++;
                        $this->components->warn("{$page->url}: site could not be read");

                        return;
                    }

                    $read++;
                    $image = OgImageFetcher::needsFetch($page) && $images->fetch($page) ? ', OG image copied' : '';
                    $this->components->info("{$page->url}: meta saved{$image}");
                } catch (PageMetaException $e) {
                    $failed++;
                    Log::warning('pages:fetch-meta failed for a page', ['page_id' => $page->id, 'error' => $e->getMessage()]);
                    $this->components->error("{$page->url}: {$e->getMessage()}");
                }
            });

        $this->components->info("Pages read: {$read}, not readable: {$unreadable}, failed: {$failed}.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
