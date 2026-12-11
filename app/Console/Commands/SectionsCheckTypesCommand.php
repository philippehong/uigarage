<?php

/**
 * SectionsCheckTypesCommand
 *
 * `php artisan sections:check-types` runs the AI type check (spec 008) on
 * pages already in review, for pages captured before the check existed.
 * It runs here, not on the queue, and prints what changed per page.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. handle() - every page in review, or one website or page
 * ---------------------------------------------------------
 *
 * @see App\Services\Learning\SectionTypeChecker
 */

namespace App\Console\Commands;

use App\Models\Page;
use App\Services\Learning\SectionTypeChecker;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sections:check-types {--website= : Only this website id} {--page= : Only this page id}')]
#[Description('Check section types of pages in review with the AI, using past review fixes as examples')]
class SectionsCheckTypesCommand extends Command
{
    // ──────────────────────────────────────────────
    // 1. handle()
    // ──────────────────────────────────────────────
    // Says up front when the check is off, so "0 changed" is not a mystery.
    public function handle(SectionTypeChecker $checker): int
    {
        if (! $checker->isEnabled()) {
            $this->components->warn('The AI type check is off. Set UIGARAGE_AUTOFILL_DRIVER to claude-cli or codex-cli, and leave UIGARAGE_TYPE_CHECK on.');

            return self::SUCCESS;
        }

        Page::query()
            ->inReview()
            ->with('website')
            ->when($this->option('website'), fn ($query, $id) => $query->where('website_id', (int) $id))
            ->when($this->option('page'), fn ($query, $id) => $query->whereKey((int) $id))
            ->orderBy('id')
            ->each(function (Page $page) use ($checker) {
                $changed = $checker->check($page);
                $this->components->info("{$page->website->domain}{$page->path}: {$changed} type(s) changed");
            });

        return self::SUCCESS;
    }
}
