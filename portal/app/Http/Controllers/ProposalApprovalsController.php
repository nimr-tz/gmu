<?php

namespace App\Http\Controllers;

use App\Models\FundingCall;
use App\Models\Proposal;
use App\Services\DonorProposals;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * The DRCP and the Director General (the owner, 16 Dec 2026): they see the calls that
 * have proposals sent up, each proposal under its call, and approve with one button.
 * The DRCP's approval goes straight to the DG; the DG's signs NIMR's letter of support.
 * Concerns go to the GMU coordinator directly, who can take a proposal back.
 */
class ProposalApprovalsController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user->hasAnyRole(['drcp', 'dg']), 403);
        $level = $user->hasRole('dg') ? 'dg' : 'drcp';

        // Calls with at least one proposal that has reached the DRCP, now or before.
        $calls = FundingCall::with(['donor', 'interests' => fn ($q) => $q->whereNotNull('pick_reason')->with('user'),
            'proposals' => fn ($q) => $q->whereNotIn('status', ['withdrawn'])->with(['leadPi', 'approvals', 'teamMembers.user'])])
            ->whereHas('proposals', fn ($q) => $q->where(fn ($q) => $q->whereNotNull('sent_to_drcp_at')->orWhereHas('approvals')))
            ->get();

        $waiting = $calls->flatMap->proposals->filter(fn ($p) => $p->status === 'approved' && $p->awaitingApprovalAt() === $level);
        $calls = $calls->sortBy(fn ($c) => [$c->proposals->contains(fn ($p) => $waiting->contains($p)) ? 0 : 1, $c->deadline?->timestamp ?? PHP_INT_MAX])->values();
        $approvedByMe = \App\Models\ProposalApproval::where('level', $level)->where('status', 'approved')->count();

        // Once the donor's deadline has passed and nothing waits on you, a call folds into "Earlier calls".
        [$calls, $earlier] = $calls->partition(fn ($c) => $c->proposals->contains(fn ($p) => $waiting->contains($p))
            || ! $c->deadline || now()->lte($c->deadline->copy()->endOfDay()));

        return view('proposals.approvals', ['calls' => $calls->values(), 'earlier' => $earlier->sortByDesc(fn ($c) => $c->deadline)->values()] + compact('level', 'waiting', 'approvedByMe'));
    }

    public function store(Request $request, Proposal $proposal)
    {
        $data = $request->validate(['level' => 'required|in:drcp,dg']);

        $this->authorize('approveAt', [$proposal, $data['level']]);

        try {
            app(DonorProposals::class)->decide($proposal, $data['level'], auth()->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $data['level'] === 'drcp'
            ? 'Approved. "' . $proposal->title . '" is now with the Director General.'
            : 'Approved, and NIMR\'s letter of support is signed. GMU sends the PI everything to apply with.');
    }
}
