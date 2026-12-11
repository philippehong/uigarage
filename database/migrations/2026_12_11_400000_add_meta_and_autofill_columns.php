<?php

/**
 * Add page meta and website auto-fill columns
 *
 * Pages keep the site's own meta description and Open Graph tags (spec
 * 006, US6). og_image_url is the address the site points to; og_image is
 * our stored AVIF copy ({path, width, height, source_url}), so the copy
 * is fetched again only when the address changes. meta_checked_at records
 * the last read, so the backfill command skips pages already read.
 *
 * Websites record what auto-fill filled in (description, industries,
 * styles, page types) and when, so review can say "suggested" and the
 * command does not ask twice.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. up()   - page meta columns, website autofill columns
 * 2. down() - drop them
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
            $table->string('meta_description', 500)->nullable()->after('original_title');
            $table->string('og_title', 500)->nullable()->after('meta_description');
            $table->string('og_description', 500)->nullable()->after('og_title');
            $table->string('og_image_url', 2048)->nullable()->after('og_description');
            $table->json('og_image')->nullable()->after('og_image_url');
            $table->timestamp('meta_checked_at')->nullable()->after('og_image');
        });

        Schema::table('websites', function (Blueprint $table) {
            $table->json('autofill')->nullable()->after('description');
            $table->timestamp('autofilled_at')->nullable()->after('autofill');
        });
    }

    // ──────────────────────────────────────────────
    // 2. down()
    // ──────────────────────────────────────────────
    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->dropColumn(['meta_description', 'og_title', 'og_description', 'og_image_url', 'og_image', 'meta_checked_at']);
        });

        Schema::table('websites', function (Blueprint $table) {
            $table->dropColumn(['autofill', 'autofilled_at']);
        });
    }
};
