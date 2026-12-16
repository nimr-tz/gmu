<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One review or return, kept for good: a track's review in a round, or the DRCP's or
 * the Director General's return. It reaches the GMU coordinator first; the PI reads it
 * once she forwards it (proposal_forward_id).
 */
class ProposalReviewEntry extends Model
{
    public const SOURCES = [
        'technical'  => 'Technical review',
        'compliance' => 'Compliance review',
        'budget'     => 'Budget review',
        'drcp'       => 'DRCP',
        'dg'         => 'Director General',
    ];

    public const DECISIONS = [
        'approved'       => ['Supports it', 'ok'],
        'needs_revision' => ['Asks for changes', 'warn'],
        'rejected'       => ['Does not support it', 'danger'],
        'returned'       => ['Returned it', 'warn'],
    ];

    protected $fillable = ['proposal_id', 'round', 'source', 'author_id', 'decision', 'comments', 'score', 'proposal_forward_id'];

    public function proposal() { return $this->belongsTo(Proposal::class); }
    public function author() { return $this->belongsTo(User::class, 'author_id'); }
    public function forward() { return $this->belongsTo(ProposalForward::class, 'proposal_forward_id'); }

    public function sourceName(): string
    {
        return self::SOURCES[$this->source] ?? ucfirst($this->source);
    }

    /** @return array{0:string,1:string} label and x-badge tone */
    public function decisionLook(): array
    {
        return self::DECISIONS[$this->decision] ?? [ucfirst(str_replace('_', ' ', $this->decision)), 'neutral'];
    }

    /** Asks the team for work: a review that wants changes or does not support it, or a return. */
    public function asksForChanges(): bool
    {
        return $this->decision !== 'approved';
    }
}
