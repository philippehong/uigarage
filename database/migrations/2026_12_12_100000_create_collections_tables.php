<?php

/**
 * Create collections and collection_items (spec 009, US3)
 *
 * A collection is a person's named list of saved pages and sections.
 * Each item stores its page (always) and its section (for a section),
 * so deleting either removes the saved item with it.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. up()   - collections, collection_items
 * 2. down() - drop both
 * ---------------------------------------------------------
 *
 * @see specs/009-pro-paywall/data-model.md
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // ──────────────────────────────────────────────
    // 1. up()
    // ──────────────────────────────────────────────
    // item_key ("page:12" or "section:34") makes "saved once per
    // collection" one unique index; a null section_id would not.
    public function up(): void
    {
        Schema::create('collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->timestamps();

            $table->unique(['user_id', 'name']);
        });

        Schema::create('collection_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->foreignId('section_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('item_key', 40);
            $table->timestamp('created_at')->nullable();

            $table->unique(['collection_id', 'item_key']);
            $table->index('page_id');
        });
    }

    // ──────────────────────────────────────────────
    // 2. down()
    // ──────────────────────────────────────────────
    public function down(): void
    {
        Schema::dropIfExists('collection_items');
        Schema::dropIfExists('collections');
    }
};
