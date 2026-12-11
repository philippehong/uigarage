<?php

/**
 * ClearHeadingTitlesCommand
 *
 * One-off cleanup for sections captured before titles became generic.
 * The station used to copy each section's first heading into its title
 * ("GitHub Platform"). Those titles only fit one site, so this clears
 * them and the section is named by its type (Hero, Logo cloud) again.
 * Titles an editor typed are kept: only exact copies of the heading go.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. handle()        - find and clear heading titles, or list them with --dry-run
 * 2. isHeadingCopy() - is this title the heading the station copied?
 * ---------------------------------------------------------
 *
 * @see station/lib/sections.mjs - no longer sets a title
 */

namespace App\Console\Commands;

use App\Models\Section;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sections:clear-heading-titles {--dry-run : List the titles without changing anything}')]
#[Description('Clear section titles that were copied from the page heading')]
class ClearHeadingTitlesCommand extends Command
{
    // ──────────────────────────────────────────────
    // 1. handle()
    // ──────────────────────────────────────────────
    // The heading stays in structured_data.copy, so nothing is lost.
    public function handle(): int
    {
        $cleared = 0;

        Section::query()->whereNotNull('title')->orderBy('id')->each(function (Section $section) use (&$cleared) {
            if (! self::isHeadingCopy($section)) {
                return;
            }

            $this->line("#{$section->id}: {$section->title}");
            $cleared++;

            if (! $this->option('dry-run')) {
                $section->title = null;
                $section->save();
            }
        });

        $this->info(($this->option('dry-run') ? 'Would clear ' : 'Cleared ')."{$cleared} heading titles.");

        return self::SUCCESS;
    }

    // ──────────────────────────────────────────────
    // 2. isHeadingCopy()
    // ──────────────────────────────────────────────
    // Same clean-up as the station did: spaces collapsed, first 120 chars.
    public static function isHeadingCopy(Section $section): bool
    {
        $heading = $section->structured_data['copy']['headings'][0] ?? null;

        if (! is_string($heading) || $section->title === null) {
            return false;
        }

        $copied = mb_substr(trim((string) preg_replace('/\s+/', ' ', $heading)), 0, 120);

        return $copied !== '' && $copied === $section->title;
    }
}
