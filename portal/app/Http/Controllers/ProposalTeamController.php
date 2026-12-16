<?php

namespace App\Http\Controllers;

use App\Models\Proposal;
use App\Models\ProposalTeamMember;
use App\Models\User;
use App\Services\DonorProposals;
use Illuminate\Http\Request;

/**
 * The team on a donor proposal (the owner, 14 and 16 Dec 2026). The lead PI chooses
 * freely from all staff, finance included, those interested in the call first, and lists
 * people outside NIMR by name. A member may step off. GMU may suggest through the
 * coordinator's team note. Once the proposal goes to GMU, the team is fixed until the
 * coordinator hands it back.
 */
class ProposalTeamController extends Controller
{
    public function store(Request $request, Proposal $proposal)
    {
        $this->authorize('manageTeam', $proposal);

        $data = $request->validate([
            'user_id' => 'required|exists:users,id',
            'role'    => 'required|in:' . implode(',', array_keys(ProposalTeamMember::ROLES)),
        ]);

        $member = User::findOrFail($data['user_id']);

        if (! $member->is_active || $member->role_id === null || $member->isSystemAdmin()) {
            return back()->with('error', 'Only active staff can join a proposal team.');
        }

        if ((int) $data['user_id'] === (int) $proposal->lead_pi_id) {
            return back()->with('error', 'That person is already the lead PI on this proposal.');
        }

        if ($proposal->teamMembers()->where('user_id', $data['user_id'])->exists()) {
            return back()->with('error', 'That person is already on the team.');
        }

        try {
            app(DonorProposals::class)->addMember($proposal, $member, $data['role'], auth()->user());
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $member->name . ' is on the team and has been told by email.');
    }

    /** Someone outside NIMR, listed by name: no sign-in for now (the owner, 16 Dec 2026). */
    public function storeOutside(Request $request, Proposal $proposal)
    {
        $this->authorize('manageTeam', $proposal);

        $data = $request->validate([
            'outside_name'        => 'required|string|max:255',
            'outside_institution' => 'required|string|max:255',
            'outside_country'     => 'required|string|max:100',
            'outside_email'       => 'nullable|email|max:255',
            'role'                => 'required|in:co_investigator,collaborator,finance',
        ], [], [
            'outside_name' => 'name', 'outside_institution' => 'institution',
            'outside_country' => 'country', 'outside_email' => 'email',
        ]);

        $row = app(DonorProposals::class)->addOutside($proposal, $data, auth()->user());

        return back()->with('success', $row->outside_name . ' is listed on the team. Upload their CV and letter of commitment under Proposal documents.');
    }

    public function destroy(Proposal $proposal, ProposalTeamMember $member)
    {
        $this->authorize('manageTeam', $proposal);
        abort_unless($member->proposal_id === $proposal->id, 404);

        app(DonorProposals::class)->removeMember($proposal, $member->load('user'), auth()->user());

        return back()->with('success', 'Removed from the team.');
    }

    /** A staff member steps off a team they were added to, while the team is still writing. */
    public function leave(Request $request, Proposal $proposal)
    {
        $member = $proposal->teamMembers()->where('user_id', auth()->id())->firstOrFail();
        abort_unless($proposal->isWithTeam(), 403, 'The proposal is with GMU. Ask the coordinator to take you off the team.');

        $data = $request->validate(['reason' => 'nullable|string|max:1000']);
        app(DonorProposals::class)->stepOff($proposal->load('leadPi'), $member->load('user'), $data['reason'] ?? null);

        return redirect()->route('dashboard')->with('success', 'You have stepped off the team on "' . $proposal->title . '". The PI and the GMU coordinator have been told.');
    }
}
