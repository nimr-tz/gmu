<?php

namespace App\Policies;

use App\Models\Proposal;
use App\Models\User;
use App\Policies\Concerns\ChecksGmuRoles;

/**
 * A proposal is confidential to its team and to the GMU officers handling it
 * (finding C4), and nobody reviews their own work (finding H2).
 */
class ProposalPolicy
{
    use ChecksGmuRoles;

    public function viewAny(User $user): bool
    {
        return true; // the listing itself is scoped to what the user may see
    }

    public function view(User $user, Proposal $proposal): bool
    {
        if ($user->isLegalOfficer()) {
            // Legal comes in once the grant is won. Until the owner settles the compliance
            // review, Legal may also open a proposal while it waits on that review.
            return $proposal->status === 'awarded' || $this->review($user, $proposal);
        }

        return $this->isGmuStaff($user)
            || $user->hasRole('research_scientist')   // reviews the technical track
            || $this->belongsToTeam($user, $proposal);
    }

    public function create(User $user): bool
    {
        return $this->runsThePipeline($user) || $user->isResearcher();
    }

    /**
     * Edit the proposal's details. GMU's planning officer and coordinator may at any time;
     * the lead PI only while the team is writing: once it goes to GMU, changes wait until
     * the coordinator hands it back.
     */
    public function update(User $user, Proposal $proposal): bool
    {
        if ($this->runsThePipeline($user)) {
            return true;
        }

        return $proposal->lead_pi_id === $user->id && $proposal->isWithTeam();
    }

    /** Choose the team: the lead PI while writing, and GMU. */
    public function manageTeam(User $user, Proposal $proposal): bool
    {
        return $this->update($user, $proposal);
    }

    /** The lead PI sends the proposal to GMU when it is ready for review. */
    public function markReady(User $user, Proposal $proposal): bool
    {
        return $proposal->lead_pi_id === $user->id && $proposal->isWithTeam();
    }

    /**
     * The coordinator's decisions: send to the reviewers, forward comments to the PI, send
     * to the DRCP, write the team note. Nobody else takes them (the owner, 14 Dec 2026).
     */
    public function coordinate(User $user, Proposal $proposal): bool
    {
        return $this->isCoordinator($user);
    }

    /** The planning officer prepares what the coordinator decides on, such as the cover note. */
    public function prepare(User $user, Proposal $proposal): bool
    {
        return $this->runsThePipeline($user);
    }

    public function delete(User $user, Proposal $proposal): bool
    {
        return $this->isCoordinator($user);
    }

    /**
     * Submit one of the three internal reviews.
     *
     * The user must own a review track, and must have no stake in the proposal:
     * a Research Scientist who is the lead PI cannot sign off their own
     * technical review (finding H2).
     */
    public function review(User $user, Proposal $proposal): bool
    {
        if ($user->reviewTrack() === null || $proposal->status !== 'internal_review') {
            return false;
        }

        return ! $this->belongsToTeam($user, $proposal);
    }

    /**
     * Record an institutional decision at a given level (finding M9).
     *
     * The DRCP and the Director General each sign their own step, once the coordinator
     * has sent the proposal up (status "approved" means it is with them).
     */
    public function approveAt(User $user, Proposal $proposal, string $level): bool
    {
        if ($proposal->status !== 'approved' || ! $this->isReviewComplete($proposal)) {
            return false;
        }

        return match ($level) {
            'drcp' => $user->hasRole('drcp'),
            'dg'   => $user->hasRole('dg'),
            default => false,
        };
    }

    private function isReviewComplete(Proposal $proposal): bool
    {
        return $proposal->isReviewComplete();
    }

    /**
     * Upload a version: anyone on the team while it is writing (the owner, 16 Dec 2026), GMU
     * while it is with GMU or the team.
     * Nobody changes the files while reviewers, the DRCP or the DG hold it.
     */
    public function manageDocuments(User $user, Proposal $proposal): bool
    {
        if ($this->runsThePipeline($user)) {
            return in_array($proposal->status, ['concept', 'under_development', 'approved', 'submitted'], true)
                && ! ($proposal->status === 'approved' && $proposal->awaitingApprovalAt() !== null);
        }

        return $this->update($user, $proposal)
            || ($proposal->isWithTeam() && $proposal->teamMembers()->where('user_id', $user->id)->exists());
    }

    /** Delete a draft version: whoever uploaded it, the lead PI, or GMU. A reviewed version stays. */
    public function deleteDocument(User $user, Proposal $proposal, \App\Models\ProposalDocument $document): bool
    {
        return $this->manageDocuments($user, $proposal) && ! $document->wentToReview()
            && ($document->uploaded_by === $user->id || $this->update($user, $proposal));
    }

    private function belongsToTeam(User $user, Proposal $proposal): bool
    {
        if ($proposal->lead_pi_id === $user->id || $proposal->assigned_officer_id === $user->id) {
            return true;
        }

        return $proposal->teamMembers()->where('user_id', $user->id)->exists();
    }
}
