<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A late window for concept notes (the owner, 15 Dec 2026): after the deadline GMU
 * is sometimes asked to let a latecomer in. GMU reopens the call for a short time,
 * and it closes again by itself at the moment stored here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seed_calls', function (Blueprint $table) {
            $table->dateTime('concept_reopened_until')->nullable()->after('concept_deadline');
        });
    }

    public function down(): void
    {
        Schema::table('seed_calls', function (Blueprint $table) {
            $table->dropColumn('concept_reopened_until');
        });
    }
};
