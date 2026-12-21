<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Concept-note reviewers have 48 hours, after which the portal takes the note back for
 * GMU to give to someone else (the team, 21 Dec 2026). released_at marks that, apart from
 * a reviewer GMU withdrew or one who said they cannot review it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seed_reviewer_assignments', function (Blueprint $table) {
            $table->timestamp('released_at')->nullable()->after('removed_at');
        });

        // Notes already with a reviewer: a full 48 hours from now, so nobody loses one the moment this ships.
        $submitted = DB::table('seed_reviews')->whereNotNull('submitted_at')
            ->join('seed_review_rounds', 'seed_review_rounds.id', '=', 'seed_reviews.seed_review_round_id')
            ->whereNull('seed_review_rounds.decided_at')->select('seed_reviews.seed_reviewer_assignment_id');
        DB::table('seed_reviewer_assignments')->where('stage', 'concept')->whereNull('removed_at')
            ->whereIn('seed_application_id', DB::table('seed_applications')->where('status', 'concept_review')->select('id'))
            ->whereNotIn('id', $submitted)
            ->update(['due_at' => now()->addHours(48)]);
    }

    public function down(): void
    {
        Schema::table('seed_reviewer_assignments', function (Blueprint $table) {
            $table->dropColumn('released_at');
        });
    }
};
