<?php

/**
 * Stores the single editable homepage hero used by the public site and Filament.
 * 1. up() creates the row with the existing hero copy and the announcement.
 * 2. down() removes the settings table.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A fixed key gives the admin and the public page the same record.
        Schema::create('homepage_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('tagline');
            $table->text('description');
            $table->string('banner_badge')->nullable();
            $table->string('banner_copy')->nullable();
            $table->string('banner_path')->nullable();
        });

        DB::table('homepage_settings')->insert([
            'id' => 1,
            'tagline' => 'Real website pages, split into sections',
            'description' => 'Open any page to see every section outlined. Copy a section to your AI tool as an image with its details.',
            'banner_badge' => 'New',
            'banner_copy' => 'UI Garage now works inside Claude',
            'banner_path' => '/mcp-setup',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('homepage_settings');
    }
};
