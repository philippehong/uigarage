<?php

/**
 * Create catalog tables
 *
 * The library itself: websites, their pages, one capture per page and
 * device, and the sections cut from each page, plus their tag pivots.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. up()   - websites, style_website, pages, captures, sections,
 *             section_style, keyword_section, color_bucket_section
 * 2. down() - drop them in reverse order
 * ---------------------------------------------------------
 *
 * @see specs/001-first-real-slice/data-model.md - every column explained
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
        // Websites: one brand. Domain and slug are unique because the slug
        // is the public URL (/sites/stripe) and the domain is how editors
        // avoid adding the same site twice.
        Schema::create('websites', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('domain')->unique();
            $table->foreignId('industry_id')->nullable()->constrained('industries')->nullOnDelete();
            $table->foreignId('secondary_industry_id')->nullable()->constrained('industries')->nullOnDelete();
            $table->text('description')->nullable();
            $table->string('status', 16)->default('queued')->index();
            $table->foreignId('claimed_by_station_id')->nullable()->constrained('stations')->nullOnDelete();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('style_website', function (Blueprint $table) {
            $table->foreignId('style_id')->constrained()->cascadeOnDelete();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->primary(['style_id', 'website_id']);
        });

        // Pages: one URL of a website. The slug comes from the path and is
        // unique per website (/sites/stripe/pricing).
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->string('url', 2048);
            $table->string('path', 1024);
            $table->string('slug');
            $table->string('title')->nullable();
            $table->foreignId('page_type_id')->nullable()->constrained()->nullOnDelete();
            $table->text('description')->nullable();
            $table->string('status', 16)->default('queued')->index();
            $table->string('failed_step', 16)->nullable();
            $table->string('failure_reason', 32)->nullable();
            $table->string('failure_message', 1000)->nullable();
            $table->text('rejection_reason')->nullable();
            $table->boolean('is_truncated')->default(false);
            $table->unsignedInteger('low_confidence_count')->default(0);
            $table->string('tagger_driver', 32)->nullable();
            $table->string('tagger_model', 64)->nullable();
            $table->string('prompt_version', 32)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('submitted_at')->nullable()->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamps();

            $table->unique(['website_id', 'slug']);
        });

        // Captures: the current master image of a page on one device. One
        // row per page and device in this slice; history comes later.
        Schema::create('captures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->string('device', 8);
            $table->string('master_path', 1024);
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->unsignedSmallInteger('css_width');
            $table->unsignedTinyInteger('density');
            $table->unsignedBigInteger('file_size');
            $table->string('browser_version', 64)->nullable();
            $table->timestamp('captured_at');
            $table->timestamps();

            $table->unique(['page_id', 'device']);
        });

        // Sections: a position on the page's master. Boxes and public image
        // paths are JSON keyed by device, because a section can be missing
        // on one device (hidden on mobile).
        Schema::create('sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('slug');
            $table->foreignId('section_type_id')->constrained()->restrictOnDelete();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->text('layout_notes')->nullable();
            $table->json('boxes');
            $table->json('palette')->nullable();
            $table->json('structured_data')->nullable();
            $table->string('landmark', 16)->nullable();
            $table->json('uncertain_fields')->nullable();
            $table->json('low_confidence_fields')->nullable();
            $table->json('ai_suggestions')->nullable();
            $table->json('pending_keywords')->nullable();
            $table->json('images')->nullable();
            $table->boolean('is_hidden')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['page_id', 'slug']);
            $table->unique(['page_id', 'position']);
            $table->index(['section_type_id', 'published_at']);
        });

        Schema::create('section_style', function (Blueprint $table) {
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->foreignId('style_id')->constrained()->cascadeOnDelete();
            $table->primary(['section_id', 'style_id']);
        });

        Schema::create('keyword_section', function (Blueprint $table) {
            $table->foreignId('keyword_id')->constrained()->cascadeOnDelete();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->primary(['keyword_id', 'section_id']);
        });

        // A bucket can appear once per role: "blue" as background and "blue"
        // as accent are two rows.
        Schema::create('color_bucket_section', function (Blueprint $table) {
            $table->foreignId('color_bucket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->string('role', 16);
            $table->primary(['color_bucket_id', 'section_id', 'role']);
        });
    }

    // ──────────────────────────────────────────────
    // 2. down()
    // ──────────────────────────────────────────────
    public function down(): void
    {
        Schema::dropIfExists('color_bucket_section');
        Schema::dropIfExists('keyword_section');
        Schema::dropIfExists('section_style');
        Schema::dropIfExists('sections');
        Schema::dropIfExists('captures');
        Schema::dropIfExists('pages');
        Schema::dropIfExists('style_website');
        Schema::dropIfExists('websites');
    }
};
