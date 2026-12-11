<?php

/**
 * StyleGuidesRebuildCommand (`style-guides:rebuild`)
 *
 * Rebuilds the style guide of every published website, or one, right
 * away (not queued). Use after changing the guide rules or after
 * `fonts:backfill`.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Signature - {--website=} slug or id
 * 2. handle()  - build each website, report built and removed guides
 * ---------------------------------------------------------
 *
 * @see App\Services\StyleGuides\StyleGuideBuilder
 */

namespace App\Console\Commands;

use App\Models\Website;
use App\Services\StyleGuides\StyleGuideBuilder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

// ──────────────────────────────────────────────
// 1. Signature
// ──────────────────────────────────────────────
#[Signature('style-guides:rebuild {--website= : Only this website (slug or id)}')]
#[Description('Rebuild website style guides from their published pages')]
class StyleGuidesRebuildCommand extends Command
{
    // ──────────────────────────────────────────────
    // 2. handle()
    // ──────────────────────────────────────────────
    public function handle(StyleGuideBuilder $builder): int
    {
        $query = Website::query()->orderBy('id');
        $only = $this->option('website');
        if (is_string($only) && $only !== '') {
            $query->where(fn ($where) => $where->where('slug', $only)->orWhere('id', ctype_digit($only) ? (int) $only : 0));
        } else {
            // Without --website, sites with a guide are included too, so
            // a guide whose pages were all unpublished gets removed.
            $query->where(fn ($where) => $where->whereNotNull('published_at')->orWhereHas('styleGuide'));
        }

        $websites = $query->get();
        if ($websites->isEmpty()) {
            $this->warn('No matching website.');

            return self::FAILURE;
        }

        foreach ($websites as $website) {
            $guide = $builder->build($website);
            $this->line($guide === null
                ? "{$website->name}: no published page, guide removed"
                : "{$website->name}: built from {$guide->page_count} pages and {$guide->section_count} sections");
        }

        return self::SUCCESS;
    }
}
