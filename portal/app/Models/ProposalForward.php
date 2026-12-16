<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What the GMU coordinator sent the PI: her cover note and the comments she passed on,
 * exactly as their authors wrote them. Comments reach the PI only this way.
 */
class ProposalForward extends Model
{
    protected $fillable = ['proposal_id', 'sent_by', 'note', 'sends_back'];

    protected $casts = ['sends_back' => 'boolean'];

    public function proposal() { return $this->belongsTo(Proposal::class); }
    public function sentBy() { return $this->belongsTo(User::class, 'sent_by'); }
    public function entries() { return $this->hasMany(ProposalReviewEntry::class); }
}
