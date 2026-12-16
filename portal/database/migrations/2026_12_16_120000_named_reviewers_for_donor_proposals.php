<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Donor proposal reviews (the owner, 16 Dec 2026): two tracks, a scientist for the
 * technical review and the finance officer for the budget, each named by the GMU
 * coordinator with a due date. A reviewer can say they can't review it, with a reason,
 * and the coordinator and the reviewer are told once when a review is late.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposal_reviews', function (Blueprint $table) {
            $table->date('due_on')->nullable();
            $table->timestamp('assigned_at')->nullable();
            $table->text('declined_reason')->nullable();
            $table->timestamp('late_told_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('proposal_reviews', function (Blueprint $table) {
            $table->dropColumn(['due_on', 'assigned_at', 'declined_reason', 'late_told_at']);
        });
    }
};
