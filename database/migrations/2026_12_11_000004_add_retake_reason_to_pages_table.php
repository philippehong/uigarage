<?php

/**
 * Add the retake reason to pages
 *
 * "Reject and retake" sends a page back to the station with the editor's
 * reason ("the video had not loaded"). The new capture replaces every
 * section, so the reason is kept on the page and shown on review.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. up()   - retake_reason after description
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
            $table->text('retake_reason')->nullable()->after('description');
        });
    }

    // ──────────────────────────────────────────────
    // 2. down()
    // ──────────────────────────────────────────────
    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->dropColumn('retake_reason');
        });
    }
};
