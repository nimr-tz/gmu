<?php

namespace App\Http\Controllers;

use App\Models\Proposal;
use App\Models\ProposalTeamMember;
use App\Models\User;
use App\Services\DonorProposals;
use Illuminate\Http\Request;

/**
 * The research team on a proposal (audit finding M7). The lead PI chooses the team
 * freely from all staff, those interested in the call first; GMU may suggest through
 * the coordinator's team note (the owner, 14 Dec 2026).
 */
class ProposalTeamController extends Controller
{
    public function store(Request $request, Proposal $proposal)
    {
        $this->authorize('manageTeam', $proposal);

        $data = $request->validate([
            'user_id' => 'required|exists:users,id',
            'role'    => 'required|in:co_investigator,collaborator',
        ]);

        $member = User::findOrFail($data['user_id']);

        if (! $member->is_active || ! $member->isResearcher()) {
            return back()->with('error', 'Only active staff can join a proposal team.');
        }

        if ((int) $data['user_id'] === (int) $proposal->lead_pi_id) {
            return back()->with('error', 'That person is already the lead PI on this proposal.');
        }

        if ($proposal->teamMembers()->where('user_id', $data['user_id'])->exists()) {
            return back()->with('error', 'That person is already on the team.');
        }

        app(DonorProposals::class)->addMember($proposal, $member, $data['role'], auth()->user());

        return back()->with('success', $member->name . ' is on the team and has been told by email.');
    }

    public function destroy(Proposal $proposal, ProposalTeamMember $member)
    {
        $this->authorize('manageTeam', $proposal);

        app(DonorProposals::class)->removeMember($proposal, $member->load('user'), auth()->user());

        return back()->with('success', 'Removed from the team.');
    }
}
