<?php

namespace App\Policies;

use App\Models\FundingCall;
use App\Models\User;
use App\Policies\Concerns\ChecksGmuRoles;

/**
 * Calls are institution-wide information: everyone with a role may read them,
 * only the GMU may post, amend or withdraw them (finding C4).
 */
class FundingCallPolicy
{
    use ChecksGmuRoles;

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, FundingCall $call): bool
    {
        // Drafts are not circulated until the GMU opens them, and an open call is held until its opening date.
        if ($this->runsThePipeline($user)) {
            return true;
        }
        // A call whose PI was named to GMU is never announced: the approvers and its own teams see it (the owner, 16 Dec 2026).
        if ($call->isNamed()) {
            return $user->hasAnyRole(['drcp', 'dg']) || self::onItsTeams($user, $call);
        }

        return $call->status !== 'draft' && ($call->status !== 'open' || $call->isLive());
    }

    /** Someone leading or on the team of one of the call's proposals. */
    public static function onItsTeams(User $user, FundingCall $call): bool
    {
        return $call->proposals()->where(fn ($q) => $q->where('lead_pi_id', $user->id)
            ->orWhereHas('teamMembers', fn ($m) => $m->where('user_id', $user->id)))->exists();
    }

    public function create(User $user): bool
    {
        return $this->runsThePipeline($user);
    }

    public function update(User $user, FundingCall $call): bool
    {
        return $this->runsThePipeline($user);
    }

    public function delete(User $user, FundingCall $call): bool
    {
        return $this->isCoordinator($user);
    }

    /** Researchers register interest until GMU's interest deadline; GMU staff do not compete for their own calls. */
    public function expressInterest(User $user, FundingCall $call): bool
    {
        return $user->isResearcher() && $call->interestOpen();
    }

    /** Selecting the PIs from those interested is the GMU coordinator's decision. */
    public function selectTeam(User $user, FundingCall $call): bool
    {
        return $this->isCoordinator($user);
    }

    /** Motivations and experience submitted by colleagues are not public reading. */
    public function viewInterests(User $user, FundingCall $call): bool
    {
        return $this->runsThePipeline($user);
    }
}
