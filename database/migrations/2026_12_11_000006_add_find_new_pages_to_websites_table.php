<?php

/**
 * Add find_new_pages to websites
 *
 * A website that already has pages is normally captured again page by
 * page (retakes). find_new_pages tells the station, once, to look at the
 * site's main navigation again and capture the pages we do not have yet.
 * The finish step turns it off.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. up()   - boolean after status, off by default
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
        Schema::table('websites', function (Blueprint $table) {
            $table->boolean('find_new_pages')->default(false)->after('status');
        });
    }

    // ──────────────────────────────────────────────
    // 2. down()
    // ──────────────────────────────────────────────
    public function down(): void
    {
        Schema::table('websites', function (Blueprint $table) {
            $table->dropColumn('find_new_pages');
        });
    }
};
