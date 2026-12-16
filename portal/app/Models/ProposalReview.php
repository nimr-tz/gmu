<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One review track on a donor proposal (the owner, 16 Dec 2026): technical (a scientist)
 * or budget (the finance officer), named by the GMU coordinator with a due date. Its
 * decision in each round is kept in proposal_review_entries.
 */
class ProposalReview extends Model
{
    protected $fillable = [
        'proposal_id', 'reviewer_id', 'review_type', 'status', 'comments', 'score', 'reviewed_at',
        'due_on', 'assigned_at', 'declined_reason', 'late_told_at',
    ];

    protected $casts = ['reviewed_at' => 'datetime', 'due_on' => 'date', 'assigned_at' => 'datetime', 'late_told_at' => 'datetime'];

    public function proposal() { return $this->belongsTo(Proposal::class); }
    public function reviewer() { return $this->belongsTo(User::class, 'reviewer_id'); }

    public function trackName(): string
    {
        return Proposal::TRACKS[$this->review_type] ?? ucfirst($this->review_type);
    }

    /** Still to file in this round: named, not yet supporting it, nothing filed since it was sent. */
    public function isOpen(): bool
    {
        return $this->reviewer_id !== null && $this->status === 'pending';
    }

    /** Past the end of its due day with nothing filed. */
    public function isLate(): bool
    {
        return $this->isOpen() && $this->due_on !== null && now()->gt($this->due_on->copy()->endOfDay());
    }
}
