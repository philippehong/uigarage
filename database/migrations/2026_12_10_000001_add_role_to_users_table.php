<?php

/**
 * Add role to users
 *
 * Gives every user a role (member, editor, admin). Only editors and admins
 * can open the Filament admin and approve pages before they are published.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. up()   - add the `role` column, default "member"
 * 2. down() - remove it
 * ---------------------------------------------------------
 *
 * @see UserRole - the allowed values
 */

use App\Enums\UserRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // ──────────────────────────────────────────────
    // 1. up()
    // ──────────────────────────────────────────────
    // Default "member" means every existing and new account starts with
    // no admin access. Staff are promoted by hand.
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 16)->default('member')->index()->after('email');
        });
    }

    // ──────────────────────────────────────────────
    // 2. down()
    // ──────────────────────────────────────────────
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};
