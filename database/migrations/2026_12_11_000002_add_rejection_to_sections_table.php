<?php

/**
 * Add rejection to sections
 *
 * An editor can reject one section during review and say why (spec 004,
 * US2). The reason feeds `php artisan review:lessons`, which turns repeat
 * mistakes into fixes for the capture script.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. up()   - reason, note, who and when
 * 2. down() - drop them
 * ---------------------------------------------------------
 *
 * @see SectionRejectionReason - allowed reasons
 */

use App\Enums\SectionRejectionReason;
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
            $table->string('rejection_reason', 32)->nullable()->after('is_hidden');
            $table->text('rejection_note')->nullable()->after('rejection_reason');
            $table->foreignId('rejected_by')->nullable()->after('rejection_note')->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable()->after('rejected_by');
        });
    }

    // ──────────────────────────────────────────────
    // 2. down()
    // ──────────────────────────────────────────────
    public function down(): void
    {
        Schema::table('sections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rejected_by');
            $table->dropColumn(['rejection_reason', 'rejection_note', 'rejected_at']);
        });
    }
};
