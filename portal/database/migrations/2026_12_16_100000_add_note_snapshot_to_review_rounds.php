<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The note as the reviewers received it in each round: its title, sections,
 * tick-box answers and budget. An application keeps only its latest text, so
 * this is how a reviewer of a revised note sees which sections changed since
 * they last read it (owner, 15 Dec 2026). Rounds opened before this have none.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seed_review_rounds', function (Blueprint $table) {
            $table->json('snapshot')->nullable()->after('responded_at');
        });
    }

    public function down(): void
    {
        Schema::table('seed_review_rounds', function (Blueprint $table) {
            $table->dropColumn('snapshot');
        });
    }
};
