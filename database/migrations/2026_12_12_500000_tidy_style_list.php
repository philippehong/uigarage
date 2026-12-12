<?php

/**
 * Tidy the style list
 *
 * Philippe's style review (2026-12-12): every style gets a group (Mood,
 * Era and movement, Technique, Layout), colour words leave the list
 * because the Color filter covers them, near duplicates merge, and seven
 * missing trends are added.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. MERGES   - old slug => the style that takes over its tags
 * 2. REMOVED  - colour words dropped with their tags
 * 3. ADDED    - new styles
 * 4. up()     - add the group column, merge, remove, add, set groups
 * 5. down()   - put the old list back (tags of removed styles are lost)
 * ---------------------------------------------------------
 *
 * A fresh database has no styles yet when this runs: the TaxonomySeeder
 * fills them later with the new list, so only the column is added then.
 *
 * @see Database\Seeders\TaxonomySeeder::STYLES - the full grouped list
 * @see App\Models\Style::GROUPS                 - group keys and labels
 */

use Database\Seeders\TaxonomySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // ──────────────────────────────────────────────
    // 1. MERGES
    // ──────────────────────────────────────────────
    // A site tagged "Clean" is now tagged "Minimal", and so on. "Modern"
    // has no target: it fitted almost every site, so it told people nothing.
    private const MERGES = [
        'clean' => 'minimal',
        'vintage' => 'retro',
        'startup' => 'tech',
        'modern' => null,
    ];

    // ──────────────────────────────────────────────
    // 2. REMOVED
    // ──────────────────────────────────────────────
    // The Color filter (hue + tone) already answers these.
    private const REMOVED = ['dark-mode', 'monochrome', 'pastel', 'colorful', 'gradient'];

    // ──────────────────────────────────────────────
    // 3. ADDED
    // ──────────────────────────────────────────────
    private const ADDED = ['Neo-brutalism', 'Claymorphism', 'Skeuomorphic', 'Maximalist', 'Pixel', 'Neon', 'Motion-led'];

    // ──────────────────────────────────────────────
    // 4. up()
    // ──────────────────────────────────────────────
    public function up(): void
    {
        if (! Schema::hasColumn('styles', 'group')) {
            Schema::table('styles', function (Blueprint $table) {
                $table->string('group', 16)->nullable()->after('slug');
            });
        }

        if (! DB::table('styles')->exists()) {
            return;
        }

        DB::transaction(function () {
            foreach (self::MERGES as $from => $to) {
                $this->moveTags($from, $to);
            }
            foreach (self::REMOVED as $slug) {
                $this->moveTags($slug, null);
            }
            foreach (self::ADDED as $name) {
                DB::table('styles')->insertOrIgnore([
                    'name' => $name,
                    'slug' => TaxonomySeeder::slugFor($name),
                    'position' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            $this->applyGroupsAndOrder();
        });
    }

    // Copies a style's website and section tags to $to (skipping ones the
    // target already has), then deletes the style. Its pivot rows go with
    // it through the cascading foreign keys.
    private function moveTags(string $from, ?string $to): void
    {
        $fromId = DB::table('styles')->where('slug', $from)->value('id');
        if ($fromId === null) {
            return;
        }

        $toId = $to === null ? null : DB::table('styles')->where('slug', $to)->value('id');
        if ($toId !== null) {
            foreach (['style_website' => 'website_id', 'section_style' => 'section_id'] as $pivot => $owner) {
                $owners = DB::table($pivot)->where('style_id', $fromId)->pluck($owner);
                foreach ($owners as $ownerId) {
                    DB::table($pivot)->insertOrIgnore(['style_id' => $toId, $owner => $ownerId]);
                }
            }
        }

        DB::table('style_website')->where('style_id', $fromId)->delete();
        DB::table('section_style')->where('style_id', $fromId)->delete();
        DB::table('styles')->where('id', $fromId)->delete();
    }

    // Group and position follow the seeder's list. Styles an editor added
    // in the admin keep no group and go after the list.
    private function applyGroupsAndOrder(): void
    {
        $position = 0;
        foreach (TaxonomySeeder::STYLES as $group => $names) {
            foreach ($names as $name) {
                DB::table('styles')
                    ->where('slug', TaxonomySeeder::slugFor($name))
                    ->update(['group' => $group, 'position' => $position++]);
            }
        }
        DB::table('styles')->whereNull('group')->update(['position' => DB::raw('position + '.$position)]);
    }

    // ──────────────────────────────────────────────
    // 5. down()
    // ──────────────────────────────────────────────
    // The old styles come back without tags; merged tags stay on their
    // new style. New styles that nothing uses are removed.
    public function down(): void
    {
        if (DB::table('styles')->exists()) {
            $old = ['Clean', 'Vintage', 'Startup', 'Modern', 'Dark mode', 'Monochrome', 'Pastel', 'Colorful', 'Gradient'];
            foreach ($old as $name) {
                DB::table('styles')->insertOrIgnore([
                    'name' => $name,
                    'slug' => TaxonomySeeder::slugFor($name),
                    'position' => (int) DB::table('styles')->max('position') + 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            foreach (self::ADDED as $name) {
                $id = DB::table('styles')->where('slug', TaxonomySeeder::slugFor($name))->value('id');
                $used = DB::table('style_website')->where('style_id', $id)->exists()
                    || DB::table('section_style')->where('style_id', $id)->exists();
                if ($id !== null && ! $used) {
                    DB::table('styles')->where('id', $id)->delete();
                }
            }
        }

        Schema::table('styles', function (Blueprint $table) {
            $table->dropColumn('group');
        });
    }
};
