<?php

namespace App\Models\Seed;

use App\Models\User;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;

/**
 * A reviewer on one application at one stage. The reviewer declares any
 * conflict of interest before the application is shown to them; the applicant
 * only ever sees the label (Reviewer A, B...).
 */
class SeedReviewerAssignment extends Model
{
    use LogsActivity;

    protected $fillable = ['stage', 'reviewer_id', 'label', 'coi_status', 'coi_note', 'coi_declared_at', 'assigned_by', 'removed_at',
        'sent_at', 'due_at', 'opened_at', 'released_at', 'declined_at', 'decline_note', 'name_warning'];

    protected function casts(): array
    {
        return ['coi_declared_at' => 'datetime', 'removed_at' => 'datetime', 'sent_at' => 'datetime', 'due_at' => 'datetime',
            'opened_at' => 'datetime', 'released_at' => 'datetime', 'declined_at' => 'datetime'];
    }

    public function application()
    {
        return $this->belongsTo(SeedApplication::class, 'seed_application_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function reviews()
    {
        return $this->hasMany(SeedReview::class);
    }

    /** Still on the panel: not removed and no conflict declared. */
    public function scopeActive($query)
    {
        return $query->whereNull('removed_at')->where('coi_status', '!=', 'conflict');
    }

    public function isActive(): bool
    {
        return $this->removed_at === null && $this->coi_status !== 'conflict';
    }

    /** A concept-note reviewer's 48 hours have run out (the clock starts when GMU sends the note). */
    public function timeIsUp(): bool
    {
        return $this->due_at !== null && $this->due_at->lte(now());
    }

    /** Why this reviewer's place is empty, for GMU: "cannot review this note", "ran out of time"… */
    public function leftBecause(): string
    {
        return match (true) {
            $this->declined_at !== null => 'cannot review this note',
            $this->released_at !== null => 'did not submit in ' . \App\Services\SeedGrant\Workflow::REVIEW_HOURS . ' hours',
            default                     => 'was withdrawn by GMU',
        };
    }

    /** This reviewer's review in a round, if they have submitted one. */
    public function submittedIn(?SeedReviewRound $round): ?SeedReview
    {
        return $round?->reviews->first(fn ($r) => $r->seed_reviewer_assignment_id === $this->id && $r->isSubmitted());
    }

    public function canReview(): bool
    {
        return $this->removed_at === null && $this->coi_status === 'none';
    }

    public function auditLabel(): string
    {
        return 'Reviewer ' . $this->label . ' (' . $this->stage . ') on ' . ($this->application?->reference ?? '#' . $this->seed_application_id);
    }
}
