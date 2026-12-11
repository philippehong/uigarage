<?php

/**
 * Add style guide edits
 *
 * Editors can fix a website's style guide in admin: the summary, labels,
 * hidden items, the brand colour and the main fonts. The edits live on
 * the website, so a rebuild (or a guide that is deleted and built again)
 * keeps them. The guide keeps its unedited data in raw_data, so the admin
 * still lists hidden items and an edit never needs a full rebuild.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. up()   - websites.style_guide_edits, website_style_guides.raw_data
 * 2. down() - drop both
 * ---------------------------------------------------------
 *
 * @see StyleGuideEdits - applies the edits
 */

use App\Services\StyleGuides\StyleGuideEdits;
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
            $table->json('style_guide_edits')->nullable();
        });

        // Null on guides built before this column: their data is the raw data.
        Schema::table('website_style_guides', function (Blueprint $table) {
            $table->json('raw_data')->nullable();
        });
    }

    // ──────────────────────────────────────────────
    // 2. down()
    // ──────────────────────────────────────────────
    public function down(): void
    {
        Schema::table('website_style_guides', function (Blueprint $table) {
            $table->dropColumn('raw_data');
        });

        Schema::table('websites', function (Blueprint $table) {
            $table->dropColumn('style_guide_edits');
        });
    }
};
