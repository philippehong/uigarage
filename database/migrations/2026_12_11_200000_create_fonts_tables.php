<?php

/**
 * Create fonts and font_page
 *
 * Spec 006: fonts are stored once (normalised name, where they come
 * from) and linked to the pages that use them, with the role they play
 * (heading, body, button, code), the weights used and how often.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. up()   - fonts, font_page
 * 2. down() - drop both
 * ---------------------------------------------------------
 *
 * @see specs/006-site-style-guide/data-model.md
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
        Schema::create('fonts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            // google, adobe, fontshare, bunny, self_hosted, system, unknown
            $table->string('source', 16)->default('unknown');
            $table->string('source_url', 500)->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        // One row per font, page and role. file_host is kept for later
        // checks only and is never shown on the public site.
        Schema::create('font_page', function (Blueprint $table) {
            $table->foreignId('font_id')->constrained()->cascadeOnDelete();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->string('role', 16);
            $table->json('weights');
            $table->unsignedInteger('uses')->default(0);
            $table->string('file_host', 255)->nullable();
            $table->boolean('is_uncertain')->default(false);

            $table->primary(['font_id', 'page_id', 'role']);
            $table->index(['page_id']);
        });
    }

    // ──────────────────────────────────────────────
    // 2. down()
    // ──────────────────────────────────────────────
    public function down(): void
    {
        Schema::dropIfExists('font_page');
        Schema::dropIfExists('fonts');
    }
};
