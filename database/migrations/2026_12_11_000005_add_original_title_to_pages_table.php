<?php

/**
 * Add the page's original title
 *
 * pages.title is now our own display name ("GitHub Pricing"). The site's
 * HTML title ("GitHub plans and pricing · GitHub") moves to
 * original_title, kept for the review screen and search.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. up()   - original_title after title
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
        Schema::table('pages', function (Blueprint $table) {
            $table->string('original_title', 255)->nullable()->after('title');
        });
    }

    // ──────────────────────────────────────────────
    // 2. down()
    // ──────────────────────────────────────────────
    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->dropColumn('original_title');
        });
    }
};
