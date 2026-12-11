<?php

/**
 * Add more industries
 *
 * Brings an already seeded database up to the new industry list: more
 * software and AI values, "No-code" renamed, and the right industries on
 * Stripe, GitHub and Linear.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. NEW_CHILDREN        - the values added, by parent slug
 * 2. WEBSITE_INDUSTRIES  - main and second industry per domain
 * 3. up()                - rename, add, then set the three websites
 * 4. down()              - undo the rename and the additions
 * ---------------------------------------------------------
 *
 * A fresh database has no industries when this runs (the TaxonomySeeder
 * fills them later and already holds the new list), so every step checks
 * that its rows exist first and does nothing otherwise.
 *
 * @see TaxonomySeeder - the full list for fresh installs
 */

use Database\Seeders\TaxonomySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    // ──────────────────────────────────────────────
    // 1. NEW_CHILDREN
    // ──────────────────────────────────────────────
    // Same names as the seeder, so the seeder finds them by slug later and
    // never adds a second copy.
    private const NEW_CHILDREN = [
        'saas-and-software' => ['Project management', 'Cloud and hosting', 'Databases and backend', 'Monitoring and observability', 'Website builders', 'Email and newsletters', 'Forms and scheduling'],
        'ai' => ['AI coding', 'AI models and labs', 'AI search'],
        'e-commerce-and-retail' => ['E-commerce platforms'],
    ];

    // ──────────────────────────────────────────────
    // 2. WEBSITE_INDUSTRIES
    // ──────────────────────────────────────────────
    // Domain => [main industry slug, second industry slug or null].
    private const WEBSITE_INDUSTRIES = [
        'stripe.com' => ['payments', 'developer-tools'],
        'github.com' => ['developer-tools', null],
        'linear.app' => ['project-management', 'developer-tools'],
    ];

    // ──────────────────────────────────────────────
    // 3. up()
    // ──────────────────────────────────────────────
    public function up(): void
    {
        // Rename keeps the row (and every website pointing at it). The slug
        // changes with the name so the seeder, which matches by slug, sees
        // it as already there. Nothing is public yet, so no old URL breaks.
        $alreadyRenamed = DB::table('industries')->where('slug', 'no-code-and-automation')->exists();

        if (! $alreadyRenamed) {
            DB::table('industries')->where('slug', 'no-code')->update([
                'name' => 'No-code and automation',
                'slug' => 'no-code-and-automation',
                'updated_at' => now(),
            ]);
        }

        // New values go after the existing children of each parent. A parent
        // that is missing means the list was never seeded: skip it.
        foreach (self::NEW_CHILDREN as $parentSlug => $names) {
            $parentId = DB::table('industries')->where('slug', $parentSlug)->value('id');

            if ($parentId === null) {
                continue;
            }

            $position = (int) DB::table('industries')->where('parent_id', $parentId)->max('position');

            foreach ($names as $name) {
                $slug = Str::slug($name);

                if (DB::table('industries')->where('slug', $slug)->exists()) {
                    continue;
                }

                $position++;
                DB::table('industries')->insert([
                    'parent_id' => $parentId,
                    'name' => $name,
                    'slug' => $slug,
                    'position' => $position,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        // Philippe asked for these three by name. A website that is not in
        // this database, or an industry that is missing, is left alone.
        foreach (self::WEBSITE_INDUSTRIES as $domain => [$mainSlug, $secondSlug]) {
            $mainId = DB::table('industries')->where('slug', $mainSlug)->value('id');

            if ($mainId === null) {
                continue;
            }

            $secondId = $secondSlug !== null ? DB::table('industries')->where('slug', $secondSlug)->value('id') : null;

            DB::table('websites')->where('domain', $domain)->update([
                'industry_id' => $mainId,
                'secondary_industry_id' => $secondId,
            ]);
        }
    }

    // ──────────────────────────────────────────────
    // 4. down()
    // ──────────────────────────────────────────────
    // The added values are removed only where no website uses them; the
    // foreign keys null out a website's industry anyway, but an editor's
    // pick is worth keeping. Website industries are not restored.
    public function down(): void
    {
        $slugs = collect(self::NEW_CHILDREN)->flatten()->map(fn (string $name) => Str::slug($name))->all();

        $usedIds = DB::table('websites')->whereNotNull('industry_id')->pluck('industry_id')
            ->merge(DB::table('websites')->whereNotNull('secondary_industry_id')->pluck('secondary_industry_id'))
            ->all();

        DB::table('industries')->whereIn('slug', $slugs)->whereNotIn('id', $usedIds)->delete();

        if (! DB::table('industries')->where('slug', 'no-code')->exists()) {
            DB::table('industries')->where('slug', 'no-code-and-automation')->update([
                'name' => 'No-code',
                'slug' => 'no-code',
                'updated_at' => now(),
            ]);
        }
    }
};
