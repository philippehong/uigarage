<?php

/**
 * DescriptionsWriteCommand
 *
 * php artisan descriptions:write [website] [--force]
 *
 * Asks Claude for the descriptions of websites captured before this
 * feature, or of one website by slug. Only empty fields are filled unless
 * --force. Each website is one API request.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. handle() - check the key, then one website at a time
 * ---------------------------------------------------------
 *
 * @see App\Services\Descriptions\DescriptionWriter
 */

namespace App\Console\Commands;

use App\Exceptions\AnthropicApiException;
use App\Models\Website;
use App\Services\Descriptions\DescriptionModel;
use App\Services\Descriptions\DescriptionWriter;
use Illuminate\Console\Command;

class DescriptionsWriteCommand extends Command
{
    protected $signature = 'descriptions:write {website? : website slug, all websites when left out} {--force : replace descriptions that already exist}';

    protected $description = 'Write website and page descriptions with Claude, for review';

    // ──────────────────────────────────────────────
    // 1. handle()
    // ──────────────────────────────────────────────
    // A failed website is reported and skipped, so one error does not stop
    // the rest.
    public function handle(DescriptionModel $model, DescriptionWriter $writer): int
    {
        if (! $model->isConfigured()) {
            $this->error('No Anthropic key. Set ANTHROPIC_API_KEY in .env first.');

            return self::FAILURE;
        }

        $websites = Website::query()
            ->when($this->argument('website'), fn ($query, $slug) => $query->where('slug', $slug))
            ->orderBy('name')
            ->get();

        foreach ($websites as $website) {
            try {
                $saved = $writer->write($website, (bool) $this->option('force'));
                $this->line("{$website->name}: ".($saved['website'] ? 'website and ' : '')."{$saved['pages']} page(s)");
            } catch (AnthropicApiException $e) {
                $this->warn("{$website->name}: skipped ({$e->getMessage()})");
            }
        }

        return self::SUCCESS;
    }
}
