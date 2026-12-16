<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProposalDocument extends Model
{
    protected $fillable = [
        'proposal_id', 'uploaded_by', 'document_type', 'title',
        'file_path', 'file_name', 'file_size', 'version', 'change_note', 'review_round',
        'proposal_team_member_id',
    ];

    /** A version that went to review stays for the record and can't be deleted. */
    public function wentToReview(): bool
    {
        return $this->review_round !== null;
    }

    public function proposal() { return $this->belongsTo(Proposal::class); }
    public function uploadedBy() { return $this->belongsTo(User::class, 'uploaded_by'); }

    /** The outside team member this paper belongs to (their CV, letter of commitment or budget part). */
    public function teamMember() { return $this->belongsTo(ProposalTeamMember::class, 'proposal_team_member_id'); }
}
