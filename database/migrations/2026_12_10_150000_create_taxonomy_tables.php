<?php

/**
 * Create taxonomy tables
 *
 * The controlled value lists from PRD section 5. The AI and editors pick
 * from these, so tags stay clean and every value has a stable public slug.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. up()   - section type groups and types, page types, industries,
 *             styles, colour buckets, keywords
 * 2. down() - drop them in reverse order
 * ---------------------------------------------------------
 *
 * @see TaxonomySeeder - fills these tables
 */

use Database\Seeders\TaxonomySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // ──────────────────────────────────────────────
    // 1. up()
    // ──────────────────────────────────────────────
    // `position` keeps the editor's order in lists and dropdowns. Slugs are
    // unique because they appear in public URLs such as /sections/hero.
    public function up(): void
    {
        Schema::create('section_type_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('section_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_type_group_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('page_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        // Industries are two levels: a parent such as "Fintech and finance"
        // and children such as "Payments". Parents have parent_id = null.
        Schema::create('industries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('industries')->restrictOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('styles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('color_buckets', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 8)->index();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('swatch', 16)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('keywords', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('slug')->unique();
            $table->string('status', 16)->default('approved')->index();
            $table->timestamps();
        });
    }

    // ──────────────────────────────────────────────
    // 2. down()
    // ──────────────────────────────────────────────
    public function down(): void
    {
        Schema::dropIfExists('keywords');
        Schema::dropIfExists('color_buckets');
        Schema::dropIfExists('styles');
        Schema::dropIfExists('industries');
        Schema::dropIfExists('page_types');
        Schema::dropIfExists('section_types');
        Schema::dropIfExists('section_type_groups');
    }
};
