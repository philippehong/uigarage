<?php

/**
 * Add icon path to websites
 *
 * The site icon shown next to a website's name (spec 004): a 256x256 PNG
 * on the public disk, from the station's capture or uploaded by an
 * editor. Null until one is found.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. up()   - add the nullable column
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
            $table->string('icon_path', 255)->nullable()->after('domain');
        });
    }

    // ──────────────────────────────────────────────
    // 2. down()
    // ──────────────────────────────────────────────
    public function down(): void
    {
        Schema::table('websites', function (Blueprint $table) {
            $table->dropColumn('icon_path');
        });
    }
};
