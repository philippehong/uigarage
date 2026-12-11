<?php

/**
 * Add search_text to sections
 *
 * Text search over screenshots (spec 006, US3). search_text holds every
 * word a section shows: its title and description, the headings and
 * buttons in its copy, the layout tree's text and the station's full
 * on-screen text. App\Support\SectionText fills it when a section is
 * saved; `sections:index-text` fills it for sections saved before.
 *
 * MySQL gets a FULLTEXT index, so a search does not read every row.
 * SQLite (tests and the cloud) has no such index; the search there falls
 * back to LIKE (App\Services\PublicSite\SectionTextSearch).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. up()   - the column, and the index on MySQL
 * 2. down() - drop both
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
        Schema::table('sections', function (Blueprint $table) {
            $table->text('search_text')->nullable()->after('structured_data');
        });

        if ($this->supportsFullText()) {
            Schema::table('sections', function (Blueprint $table) {
                $table->fullText('search_text');
            });
        }
    }

    // ──────────────────────────────────────────────
    // 2. down()
    // ──────────────────────────────────────────────
    public function down(): void
    {
        if ($this->supportsFullText()) {
            Schema::table('sections', function (Blueprint $table) {
                $table->dropFullText(['search_text']);
            });
        }

        Schema::table('sections', function (Blueprint $table) {
            $table->dropColumn('search_text');
        });
    }

    // MariaDB and PostgreSQL also support it; SQLite does not.
    private function supportsFullText(): bool
    {
        return in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb', 'pgsql'], true);
    }
};
