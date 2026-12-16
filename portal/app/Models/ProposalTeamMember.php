<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Someone on a donor proposal's team (the owner, 16 Dec 2026): any staff member, or
 * someone outside NIMR listed by name, institution, country and email. Outside members
 * don't sign in yet; the PI uploads their CV, letter of commitment and budget part.
 */
class ProposalTeamMember extends Model
{
    /** Team roles, in plain words. A Co-PI leads with the PI: only one proposal per call each. */
    public const ROLES = [
        'co_pi'           => 'Co-PI',
        'co_investigator' => 'Co-investigator',
        'collaborator'    => 'Collaborator',
        'finance'         => 'Finance',
    ];

    protected $fillable = [
        'proposal_id', 'user_id', 'role',
        'outside_name', 'outside_institution', 'outside_country', 'outside_email',
    ];

    public function proposal() { return $this->belongsTo(Proposal::class); }
    public function user() { return $this->belongsTo(User::class); }
    public function documents() { return $this->hasMany(ProposalDocument::class); }

    public function isOutside(): bool
    {
        return $this->user_id === null && $this->outside_name !== null;
    }

    public function name(): string
    {
        return $this->isOutside() ? $this->outside_name : ($this->user?->name ?? 'Former staff member');
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? ucfirst(str_replace('_', ' ', (string) $this->role));
    }
}
