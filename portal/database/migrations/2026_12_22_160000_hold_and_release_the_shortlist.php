<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GMU's decision on a concept note is held, and can change, until GMU releases the call's results to
 * everyone at once (the owner, 22 Dec 2026). The note keeps its status until then.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seed_applications', function (Blueprint $table) {
            $table->string('shortlist_choice', 10)->nullable();   // advance or decline
            $table->text('shortlist_note')->nullable();
            $table->foreignId('shortlist_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('shortlist_at')->nullable();
        });
        Schema::table('seed_calls', function (Blueprint $table) {
            $table->timestamp('shortlist_released_at')->nullable();
            $table->foreignId('shortlist_released_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('seed_applications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shortlist_by');
            $table->dropColumn(['shortlist_choice', 'shortlist_note', 'shortlist_at']);
        });
        Schema::table('seed_calls', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shortlist_released_by');
            $table->dropColumn('shortlist_released_at');
        });
    }
};
