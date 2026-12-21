<?php

namespace App\Models\Seed;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class SeedReview extends Model
{
    use LogsActivity;

    public const RECOMMENDATIONS = ['accept' => 'Accept', 'revise' => 'Revise', 'reject' => 'Reject'];

    protected $fillable = ['seed_reviewer_assignment_id', 'recommendation', 'comments', 'confidential_note', 'scores', 'question_scores', 'total', 'submitted_at'];

    protected function casts(): array
    {
        return ['scores' => 'array', 'question_scores' => 'array', 'total' => 'float', 'submitted_at' => 'datetime'];
    }

    public function round()
    {
        return $this->belongsTo(SeedReviewRound::class, 'seed_review_round_id');
    }

    public function assignment()
    {
        return $this->belongsTo(SeedReviewerAssignment::class, 'seed_reviewer_assignment_id');
    }

    public function isSubmitted(): bool
    {
        return $this->submitted_at !== null;
    }

    public function score(string $criterion): ?float
    {
        $value = $this->scores[$criterion] ?? null;

        return $value === null ? null : (float) $value;
    }

    /** The mark given to one answer in a concept note (SeedGrant::CONCEPT_QUESTIONS). */
    public function mark(string $question): ?float
    {
        $value = $this->question_scores[$question] ?? null;

        return $value === null ? null : (float) $value;
    }

    /**
     * A concept note's drafts save quietly, so submitting logs the recommendation and the total
     * in full, not only what changed since the last draft.
     */
    public function logWhole(): static
    {
        foreach (['recommendation', 'total'] as $field) {
            if ($this->exists) {
                $this->original[$field] = null;
            }
        }

        return $this;
    }

    /** What the confidential note must never reach: the applicant. */
    protected function auditableFields(): array
    {
        return ['recommendation', 'total', 'submitted_at'];
    }

    public function auditLabel(): string
    {
        return 'Review by reviewer ' . ($this->assignment?->label ?? '?') . ' in round #' . $this->seed_review_round_id;
    }
}
