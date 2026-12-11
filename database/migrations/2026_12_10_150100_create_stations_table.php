<?php

/**
 * Create stations table
 *
 * A station is a capture machine (the Mac mini). It signs in to the
 * station API with a token. Only the token's hash is stored.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. up()   - stations with token hash, last seen and revoked times
 * 2. down() - drop it
 * ---------------------------------------------------------
 *
 * @see AuthenticateStation - checks the token
 */

use App\Http\Middleware\AuthenticateStation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // ──────────────────────────────────────────────
    // 1. up()
    // ──────────────────────────────────────────────
    // A SHA-256 hash is 64 hex characters. Storing only the hash means a
    // database leak does not leak a working token.
    public function up(): void
    {
        Schema::create('stations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('token_hash', 64)->unique();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    // ──────────────────────────────────────────────
    // 2. down()
    // ──────────────────────────────────────────────
    public function down(): void
    {
        Schema::dropIfExists('stations');
    }
};
