<?php

namespace App\Http\Controllers;

use App\Models\Proposal;
use App\Models\ProposalApproval;
use App\Services\DonorProposals;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Institutional sign-off after internal review (audit finding M9): the DRCP clears the
 * proposal and it goes straight to the Director General, who approves it and signs the
 * letter of support. A return goes to the GMU coordinator, who forwards the comments to
 * the PI (the owner, 14 Dec 2026).
 */
class ProposalApprovalsController extends Controller
{
    public function store(Request $request, Proposal $proposal)
    {
        $data = $request->validate([
            'level'    => 'required|in:drcp,dg',
            'status'   => 'required|in:approved,returned',
            'comments' => 'nullable|string|max:2000|required_if:status,returned',
        ], ['comments.required_if' => 'Say what should change, so the coordinator can pass it to the team.']);

        $this->authorize('approveAt', [$proposal, $data['level']]);

        try {
            app(DonorProposals::class)->decide($proposal, $data['level'], $data['status'], $data['comments'] ?? null, auth()->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', match (true) {
            $data['status'] === 'returned' => 'Returned. Your comments have gone to the GMU coordinator, who forwards them to the team.',
            $data['level'] === 'drcp'      => 'Cleared. The proposal is now with the Director General.',
            default                        => 'Approved, and the letter of support is signed. GMU prepares the submission to the donor.',
        });
    }
}
