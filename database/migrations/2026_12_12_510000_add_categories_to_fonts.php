<?php

/**
 * Add categories to fonts
 *
 * Spec 012 (US2): each font gets a category (Sans serif, Serif, Slab
 * serif, Monospace, Script and handwritten, Display), an optional
 * subcategory (Geometric, Didone, Handwritten...) and where that answer
 * came from, so a weaker source never overwrites a stronger one.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. up()   - category, subcategory, category_source + index
 * 2. down() - drop them
 * ---------------------------------------------------------
 *
 * Fill existing fonts afterwards with `php artisan fonts:categorize`.
 *
 * @see FontCategory - the values and their trust order
 */

use App\Support\Fonts\FontCategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // ──────────────────────────────────────────────
    // 1. up()
    // ──────────────────────────────────────────────
    public function up(): void
    {
        Schema::table('fonts', function (Blueprint $table) {
            // sans-serif, serif, slab-serif, monospace, script, display
            $table->string('category', 16)->nullable()->after('is_system');
            $table->string('subcategory', 40)->nullable()->after('category');
            // editor, google, name, css, ai
            $table->string('category_source', 8)->nullable()->after('subcategory');
            $table->index('category');
        });
    }

    // ──────────────────────────────────────────────
    // 2. down()
    // ──────────────────────────────────────────────
    public function down(): void
    {
        Schema::table('fonts', function (Blueprint $table) {
            $table->dropIndex(['category']);
            $table->dropColumn(['category', 'subcategory', 'category_source']);
        });
    }
};
