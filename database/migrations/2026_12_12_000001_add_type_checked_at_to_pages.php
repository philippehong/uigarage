<?php

/**
 * Add type_checked_at to pages
 *
 * When the AI section type check (spec 008) last ran on a page. The
 * station asks the server for AI work after each website and only gets
 * pages still null here, so a page is never checked twice. A new capture
 * replaces the sections and sets it back to null.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. up()   - the column
 * 2. down() - drop it
 * ---------------------------------------------------------
 *
 * @see StationAiController
 */

use App\Http\Controllers\Station\StationAiController;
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
            $table->timestamp('type_checked_at')->nullable()->after('is_truncated');
        });
    }

    // ──────────────────────────────────────────────
    // 2. down()
    // ──────────────────────────────────────────────
    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->dropColumn('type_checked_at');
        });
    }
};
