<?php

/**
 * Create website_style_guides
 *
 * One built style guide per website (spec 006, data-model.md): the JSON
 * the public page, downloads and later the MCP read, plus what it was
 * built from.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. up()   - create the table
 * 2. down() - drop it
 * ---------------------------------------------------------
 *
 * @see WebsiteStyleGuide
 * @see specs/006-site-style-guide/contracts/style-guide-json.md
 */

use App\Models\WebsiteStyleGuide;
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
        Schema::create('website_style_guides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('version')->default(1);
            $table->json('data');
            $table->unsignedInteger('page_count')->default(0);
            $table->unsignedInteger('section_count')->default(0);
            $table->timestamp('built_at');
            $table->timestamps();
        });
    }

    // ──────────────────────────────────────────────
    // 2. down()
    // ──────────────────────────────────────────────
    public function down(): void
    {
        Schema::dropIfExists('website_style_guides');
    }
};
