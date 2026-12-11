<?php

/**
 * FetchWebsiteIconsCommand
 *
 * `php artisan websites:fetch-icons` gets the 256x256 icon of websites
 * already in the library. New websites get theirs when the station
 * finishes them; this command fills in the older ones or refreshes one.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. handle() - pick websites, fetch each, report found / not found / failed
 * ---------------------------------------------------------
 *
 * @see App\Services\Websites\WebsiteIconFetcher
 */

namespace App\Console\Commands;

use App\Exceptions\WebsiteIconException;
use App\Models\Website;
use App\Services\Websites\WebsiteIconFetcher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('websites:fetch-icons {--website= : Only this website id} {--all : Refetch websites that already have an icon}')]
#[Description('Fetch a 256x256 icon for each website that has none yet')]
class FetchWebsiteIconsCommand extends Command
{
    // ──────────────────────────────────────────────
    // 1. handle()
    // ──────────────────────────────────────────────
    // One failing website is reported and the rest still run.
    public function handle(WebsiteIconFetcher $fetcher): int
    {
        $found = 0;
        $missing = 0;
        $failed = 0;

        Website::query()
            ->when($this->option('website'), fn ($query, $id) => $query->whereKey((int) $id))
            ->when(! $this->option('all') && ! $this->option('website'), fn ($query) => $query->whereNull('icon_path'))
            ->orderBy('id')
            ->each(function (Website $website) use ($fetcher, &$found, &$missing, &$failed) {
                try {
                    if ($fetcher->fetch($website)) {
                        $found++;
                        $this->components->info("{$website->domain}: icon saved");
                    } else {
                        $missing++;
                        $this->components->warn("{$website->domain}: no readable icon, the site shows a letter");
                    }
                } catch (WebsiteIconException $e) {
                    $failed++;
                    Log::warning('websites:fetch-icons failed for a website', ['website_id' => $website->id, 'error' => $e->getMessage()]);
                    $this->components->error("{$website->domain}: {$e->getMessage()}");
                }
            });

        $this->components->info("Icons saved: {$found}, not found: {$missing}, failed: {$failed}.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
