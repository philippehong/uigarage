<?php

/**
 * Create section_cut_edits
 *
 * Every time an editor moves, adds or removes a cut line on the review
 * screen (spec 007), one row per changed section is kept here. The rows
 * feed `php artisan review:lessons`, so the station's automatic cutting
 * can be improved from real fixes.
 *
 * section_id has no foreign key on purpose: a section merged into the one
 * above is deleted, but its log row must stay.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. up()   - create the table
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
        Schema::create('section_cut_edits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('section_id')->nullable()->index();
            $table->string('device', 16);
            $table->string('action', 16);
            $table->string('heading', 120)->nullable();
            $table->json('box_before')->nullable();
            $table->json('box_after')->nullable();
            $table->timestamps();

            // review:lessons reads the newest rows first.
            $table->index('created_at');
        });
    }

    // ──────────────────────────────────────────────
    // 2. down()
    // ──────────────────────────────────────────────
    public function down(): void
    {
        Schema::dropIfExists('section_cut_edits');
    }
};
