<?php

/**
 * Add more page and section types
 *
 * Brings an already seeded database up to the longer lists Philippe
 * approved on 2026-12-11: 14 page types (Leaderboard and rankings,
 * Resources hub, ...) and 15 section types (Leaderboard and ranked list,
 * Resource cards, ...).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. PAGE_TYPES     - the page types added
 * 2. SECTION_TYPES  - the section types added, by group slug
 * 3. up()           - insert what is missing, at the end of each list
 * 4. down()         - remove the additions nothing uses
 * ---------------------------------------------------------
 *
 * A fresh database has no types when this runs (the TaxonomySeeder fills
 * them later and already holds the new list), so a missing group is
 * skipped and an existing slug is never added twice.
 *
 * @see TaxonomySeeder - the full list for fresh installs
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    // ──────────────────────────────────────────────
    // 1. PAGE_TYPES
    // ──────────────────────────────────────────────
    // Same names as the seeder, so the seeder finds them by slug later.
    private const PAGE_TYPES = [
        'Leaderboard and rankings', 'Resources hub', 'Directory and showcase', 'Solutions',
        'Enterprise', 'Security and trust center', 'Partners', 'Community and forum',
        'Help center', 'Press and newsroom', 'Book a demo', 'Free tool', 'Roadmap', 'Status page',
    ];

    // ──────────────────────────────────────────────
    // 2. SECTION_TYPES
    // ──────────────────────────────────────────────
    private const SECTION_TYPES = [
        'content' => ['Leaderboard and ranked list', 'Resource cards', 'Category and topic grid', 'Filter and sort bar', 'Table of contents', 'Related articles', 'Author bio', 'Events list'],
        'product' => ['Code snippet and API example', 'Interactive demo and product tour', 'Tabbed features'],
        'social-proof' => ['Security and compliance badges'],
        'company' => ['Job listings'],
        'conversion' => ['App download badges', 'Sticky CTA bar'],
    ];

    // ──────────────────────────────────────────────
    // 3. up()
    // ──────────────────────────────────────────────
    // Page types only go in when the list was seeded (any page type
    // exists); otherwise the seeder adds them in its own order later.
    public function up(): void
    {
        if (DB::table('page_types')->exists()) {
            $position = (int) DB::table('page_types')->max('position');
            foreach (self::PAGE_TYPES as $name) {
                if (DB::table('page_types')->where('slug', Str::slug($name))->exists()) {
                    continue;
                }
                $position++;
                DB::table('page_types')->insert(['name' => $name, 'slug' => Str::slug($name), 'position' => $position, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        foreach (self::SECTION_TYPES as $groupSlug => $names) {
            $groupId = DB::table('section_type_groups')->where('slug', $groupSlug)->value('id');
            if ($groupId === null) {
                continue;
            }

            $position = (int) DB::table('section_types')->where('section_type_group_id', $groupId)->max('position');
            foreach ($names as $name) {
                if (DB::table('section_types')->where('slug', Str::slug($name))->exists()) {
                    continue;
                }
                $position++;
                DB::table('section_types')->insert([
                    'section_type_group_id' => $groupId,
                    'name' => $name,
                    'slug' => Str::slug($name),
                    'position' => $position,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    // ──────────────────────────────────────────────
    // 4. down()
    // ──────────────────────────────────────────────
    // An addition an editor already used stays: removing it would untag
    // pages, and sections cannot lose their type at all.
    public function down(): void
    {
        $pageSlugs = array_map(fn (string $name) => Str::slug($name), self::PAGE_TYPES);
        DB::table('page_types')->whereIn('slug', $pageSlugs)
            ->whereNotIn('id', DB::table('pages')->whereNotNull('page_type_id')->select('page_type_id'))
            ->delete();

        $sectionSlugs = collect(self::SECTION_TYPES)->flatten()->map(fn (string $name) => Str::slug($name))->all();
        DB::table('section_types')->whereIn('slug', $sectionSlugs)
            ->whereNotIn('id', DB::table('sections')->select('section_type_id'))
            ->delete();
    }
};
