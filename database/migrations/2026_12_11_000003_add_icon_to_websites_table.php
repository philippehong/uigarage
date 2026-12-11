<?php

/**
 * Add the website icon
 *
 * Each website gets a 256x256 PNG of its own icon (favicon, apple touch
 * icon or manifest icon), shown next to its name on the public site.
 * icon_checked_at records the last try, so a site with no readable icon
 * is not fetched again on every run.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. up()   - icon_path and icon_checked_at after description
 * 2. down() - drop both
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
            $table->string('icon_path', 255)->nullable()->after('description');
            $table->timestamp('icon_checked_at')->nullable()->after('icon_path');
        });
    }

    // ──────────────────────────────────────────────
    // 2. down()
    // ──────────────────────────────────────────────
    public function down(): void
    {
        Schema::table('websites', function (Blueprint $table) {
            $table->dropColumn(['icon_path', 'icon_checked_at']);
        });
    }
};
