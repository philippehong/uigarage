<?php

/**
 * Add images to pages
 *
 * Stores the public, watermarked page tiles and the card image of a page
 * (spec 002). Null until the publish job or pages:rebuild-images builds them.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. up()   - add the nullable json column
 * 2. down() - drop it
 * ---------------------------------------------------------
 *
 * @see specs/002-page-first-browsing/data-model.md - the json shape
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
            $table->json('images')->nullable()->after('description');
        });
    }

    // ──────────────────────────────────────────────
    // 2. down()
    // ──────────────────────────────────────────────
    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->dropColumn('images');
        });
    }
};
