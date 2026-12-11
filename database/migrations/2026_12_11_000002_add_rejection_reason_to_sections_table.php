<?php

/**
 * Add rejection reason to sections
 *
 * An editor can now reject one section of a page instead of only hiding
 * it (spec 004). The reason is kept so the tagger can learn from it:
 * `php artisan review:lessons` turns these reasons into a lessons file.
 * A rejected section is a hidden section with a reason, so every query
 * that skips hidden sections keeps working unchanged.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. up()   - add the nullable text column
 * 2. down() - drop it
 * ---------------------------------------------------------
 */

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
        Schema::table('sections', function (Blueprint $table) {
            $table->text('rejection_reason')->nullable()->after('is_hidden');
        });
    }

    // ──────────────────────────────────────────────
    // 2. down()
    // ──────────────────────────────────────────────
    public function down(): void
    {
        Schema::table('sections', function (Blueprint $table) {
            $table->dropColumn('rejection_reason');
        });
    }
};
