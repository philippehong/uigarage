<?php

/**
 * WebsitesAutofillCommand
 *
 * `php artisan websites:autofill` fills the empty review fields of
 * websites already captured (spec 006): description from meta tags, page
 * types from rules, and with the AI driver on, industries, styles and the
 * page types the rules missed. New captures get this automatically.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. handle() - pick websites, run auto-fill on each, list what was filled
 * ---------------------------------------------------------
 *
 * @see App\Services\Autofill\WebsiteAutofill
 */

namespace App\Console\Commands;

use App\Models\Website;
use App\Services\Autofill\CliModel;
use App\Services\Autofill\WebsiteAutofill;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('websites:autofill {--website= : Only this website id} {--no-ai : Rules only, no AI call} {--force : Fill again the fields auto-fill filled before (never an editor\'s)}')]
#[Description('Fill empty website and page fields from meta tags, rules and the AI command line tool')]
class WebsitesAutofillCommand extends Command
{
    // ──────────────────────────────────────────────
    // 1. handle()
    // ──────────────────────────────────────────────
    // Says up front when the AI is off, so "nothing filled" is not a mystery.
    public function handle(WebsiteAutofill $autofill, CliModel $model): int
    {
        $useAi = ! $this->option('no-ai');

        if ($useAi && ! $model->isConfigured()) {
            $this->components->warn('AI is off (UIGARAGE_AUTOFILL_DRIVER=none): only rules run. Set it to claude-cli or codex-cli for industries and styles.');
        }

        Website::query()
            ->whereHas('pages')
            ->when($this->option('website'), fn ($query, $id) => $query->whereKey((int) $id))
            ->orderBy('id')
            ->each(function (Website $website) use ($autofill, $useAi) {
                $filled = $autofill->run($website, $useAi, (bool) $this->option('force'));
                $this->components->info($website->domain.': '.($filled === [] ? 'nothing to fill' : implode(', ', $filled)));
            });

        return self::SUCCESS;
    }
}
