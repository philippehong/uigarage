<?php

/**
 * Add review fix learning columns
 *
 * Spec 008: every fix an editor makes in review becomes a lesson.
 *
 * section_cut_edits becomes the review fix log. It already held cut
 * changes (move, split, merge, add, remove). It now also holds type
 * changes and rejections, the website the page belongs to, the type
 * before and after, and a small "context" snapshot of the block (heading,
 * buttons, landmark, position, height share, page height) so a fix still
 * makes sense after the section is gone.
 *
 * sections.type_source says where a section's type came from: null
 * (station rules), "memory" (an editor's earlier fix on this page),
 * "ai" (the AI type check) or "editor". The AI never overrides "memory"
 * or "editor".
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. up()   - fix log columns, sections.type_source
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
        Schema::table('section_cut_edits', function (Blueprint $table) {
            // Nullable: rows logged before spec 008 have no website.
            $table->foreignId('website_id')->nullable()->after('page_id')->constrained()->cascadeOnDelete();
            $table->string('type_before', 64)->nullable()->after('box_after');
            $table->string('type_after', 64)->nullable()->after('type_before');
            $table->json('context')->nullable()->after('type_after');
            // The AI type check reads the latest retype fixes.
            $table->index(['action', 'created_at']);
        });

        Schema::table('sections', function (Blueprint $table) {
            $table->string('type_source', 16)->nullable()->after('section_type_id');
        });
    }

    // ──────────────────────────────────────────────
    // 2. down()
    // ──────────────────────────────────────────────
    public function down(): void
    {
        Schema::table('sections', function (Blueprint $table) {
            $table->dropColumn('type_source');
        });

        Schema::table('section_cut_edits', function (Blueprint $table) {
            $table->dropIndex(['action', 'created_at']);
            $table->dropConstrainedForeignId('website_id');
            $table->dropColumn(['type_before', 'type_after', 'context']);
        });
    }
};
