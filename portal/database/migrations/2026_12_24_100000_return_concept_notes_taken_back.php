<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Concept notes used to go back to GMU when a reviewer's 48 hours ran out. That was a
 * mistake (the owner, 24 Dec 2026): the reviewer keeps the note. This gives back each one
 * whose place GMU has not filled. released_at is left set: Reminders::timeUp() reads it to
 * tell the reviewer and GMU, once, and then clears it.
 */
return new class extends Migration
{
    public function up(): void
    {
        $taken = DB::table('seed_reviewer_assignments as s')
            ->join('seed_applications as a', 'a.id', '=', 's.seed_application_id')
            ->join('seed_review_rounds as r', fn ($j) => $j->on('r.seed_application_id', '=', 'a.id')->where('r.stage', 'concept')->whereNull('r.decision'))
            ->join('users as u', 'u.id', '=', 's.reviewer_id')
            ->where('s.stage', 'concept')->where('s.coi_status', 'none')
            ->whereNotNull('s.released_at')->whereNotNull('s.removed_at')->whereNull('s.declined_at')
            ->whereColumn('s.removed_at', '>=', 'r.created_at')
            ->where('a.status', 'concept_review')
            ->where('u.is_active', true)->where('u.is_reviewer', true)
            ->orderByDesc('s.released_at')
            ->get(['s.id', 's.seed_application_id', 's.label']);

        foreach ($taken as $place) {
            $filled = DB::table('seed_reviewer_assignments')->where('seed_application_id', $place->seed_application_id)
                ->where('stage', 'concept')->where('label', $place->label)
                ->whereNull('removed_at')->where('coi_status', '!=', 'conflict')->exists();
            if (! $filled) {
                DB::table('seed_reviewer_assignments')->where('id', $place->id)->update(['removed_at' => null, 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // Nothing to undo: the reviewers keep their notes.
    }
};
