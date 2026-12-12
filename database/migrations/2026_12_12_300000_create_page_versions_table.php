<?php

/**
 * Create page_versions
 *
 * One row per published state of a page: when each device was captured,
 * the master images and the section cuts. Internal only, nothing shows
 * it yet (spec 010). Adds a table, changes no existing data.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. up()   - the table
 * 2. down() - drop it
 * ---------------------------------------------------------
 *
 * @see PageVersions
 */

use App\Services\Versions\PageVersions;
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
        Schema::create('page_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            // 1, 2, 3... per page, oldest first.
            $table->unsignedSmallInteger('number');
            // The newest capture date of the version's devices.
            $table->timestamp('captured_at')->nullable();
            $table->timestamp('published_at')->nullable();
            // [{device, master_path, width, height, css_width, density, file_size, browser_version, captured_at}]
            $table->json('captures');
            // [{section_id, position, slug, section_type_id, title, description, boxes}]
            $table->json('sections');
            $table->timestamps();

            $table->unique(['page_id', 'number']);
        });
    }

    // ──────────────────────────────────────────────
    // 2. down()
    // ──────────────────────────────────────────────
    public function down(): void
    {
        Schema::dropIfExists('page_versions');
    }
};
