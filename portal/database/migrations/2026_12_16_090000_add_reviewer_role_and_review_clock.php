<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Concept review as agreed with the owner on 15 Dec 2026.
 *
 * users.is_reviewer: Reviewer is a role GMU gives, on top of the person's own
 * role (a person holds one role, and a reviewer may also apply). Only people
 * holding it appear in GMU's reviewer picker.
 *
 * On each assignment, the reviewer's own clock: 72 hours from when GMU sends
 * it (sent_at, due_at), when they first opened it, and when they said they
 * could not review it. name_warning keeps the name-match warning GMU saw.
 * Reviews already under way get their clock from the moment this runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_reviewer')->default(false)->after('is_active');
        });

        Schema::table('seed_reviewer_assignments', function (Blueprint $table) {
            $table->timestamp('sent_at')->nullable()->after('assigned_by');
            $table->timestamp('due_at')->nullable()->after('sent_at');
            $table->timestamp('opened_at')->nullable()->after('due_at');
            $table->timestamp('declined_at')->nullable()->after('removed_at');
            $table->text('decline_note')->nullable()->after('declined_at');
            $table->string('name_warning', 255)->nullable()->after('decline_note');
        });

        // Everyone GMU has already asked to review keeps appearing in the picker.
        DB::table('users')->whereIn('id', DB::table('seed_reviewer_assignments')->select('reviewer_id'))->update(['is_reviewer' => true]);

        $now = now();
        $concept = fn () => DB::table('seed_reviewer_assignments')->where('stage', 'concept')->whereNull('removed_at');
        $notes = fn (string $status) => DB::table('seed_applications')->where('status', $status)->select('id');

        // Concept notes already with reviewers: those still working get their 72 hours from now
        // (no reviewer is late the moment this ships), and no declaration is asked of them.
        $submitted = DB::table('seed_reviews')->whereNotNull('submitted_at')
            ->join('seed_review_rounds', 'seed_review_rounds.id', '=', 'seed_reviews.seed_review_round_id')
            ->whereNull('seed_review_rounds.decided_at')->select('seed_reviews.seed_reviewer_assignment_id');
        $concept()->whereIn('seed_application_id', $notes('concept_review'))->whereNotIn('id', $submitted)
            ->update(['sent_at' => $now, 'due_at' => $now->copy()->addHours(72), 'coi_status' => 'none']);
        $concept()->where('coi_status', 'pending')->update(['coi_status' => 'none']);

        // Reviewers added to a screened note under the old steps, before it was sent: the note
        // was never sent to them, and GMU now picks Reviewer A and B together and sends at once.
        $concept()->whereIn('seed_application_id', $notes('screened'))->update(['removed_at' => $now]);
    }

    public function down(): void
    {
        Schema::table('seed_reviewer_assignments', function (Blueprint $table) {
            $table->dropColumn(['sent_at', 'due_at', 'opened_at', 'declined_at', 'decline_note', 'name_warning']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_reviewer');
        });
    }
};
