<?php

namespace App\Http\Controllers;

use App\Models\Proposal;
use App\Services\DonorProposals;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * The buttons that move a donor proposal between the team, the GMU coordinator, the
 * reviewers and the DRCP (the owner, 14 Dec 2026). Each one is a single step in
 * Services\DonorProposals, which also tells the people concerned.
 */
class ProposalFlowController extends Controller
{
    public function __construct(private DonorProposals $flow) {}

    /** The lead PI: "Send to GMU for review". */
    public function ready(Proposal $proposal)
    {
        $this->authorize('markReady', $proposal);

        return $this->run(fn () => $this->flow->markReady($proposal, auth()->user()),
            'Sent to GMU. The coordinator sends it to the reviewers; you can no longer change it until it comes back.');
    }

    /** The coordinator: "Send to the reviewers", naming one for each track still to support it. */
    public function sendToReviewers(Request $request, Proposal $proposal)
    {
        $this->authorize('coordinate', $proposal);

        $data = $request->validate(['reviewers' => 'array', 'reviewers.*' => 'nullable|integer']);
        $named = array_map('intval', array_filter($data['reviewers'] ?? []));

        return $this->run(fn () => $this->flow->sendToReviewers($proposal, auth()->user(), $named),
            'Sent to the reviewers. Each has been told by email, with the due date.');
    }

    /** The coordinator forwards comments to the PI with her note. */
    public function forward(Request $request, Proposal $proposal)
    {
        $this->authorize('coordinate', $proposal);

        $data = $request->validate([
            'entries'   => 'array',
            'entries.*' => 'integer',
            'note'      => 'nullable|string|max:3000',
        ]);

        return $this->run(fn () => $this->flow->forward($proposal, $data['entries'] ?? [], $data['note'] ?? null, auth()->user()),
            'Sent to the lead PI, ' . ($proposal->leadPi?->name ?? 'the PI') . '.');
    }

    /** The planning officer drafts the cover note for the coordinator. */
    public function draftNote(Request $request, Proposal $proposal)
    {
        $this->authorize('prepare', $proposal);

        $data = $request->validate(['note' => 'nullable|string|max:3000']);

        return $this->run(fn () => $this->flow->saveForwardDraft($proposal, $data['note'] ?? null, auth()->user()),
            'Draft saved. The coordinator sees it when she forwards the comments.');
    }

    /** The coordinator: "Send to the DRCP". */
    public function sendToDrcp(Proposal $proposal)
    {
        $this->authorize('coordinate', $proposal);

        return $this->run(fn () => $this->flow->sendToDrcp($proposal, auth()->user()),
            'Sent to the DRCP for clearance.');
    }

    /** The coordinator's note to the PI about the team. */
    public function teamNote(Request $request, Proposal $proposal)
    {
        $this->authorize('coordinate', $proposal);

        $data = $request->validate(['team_note' => 'nullable|string|max:2000']);

        return $this->run(fn () => $this->flow->teamNote($proposal, $data['team_note'] ?? null, auth()->user()),
            filled($data['team_note'] ?? null) ? 'Note sent to the lead PI.' : 'Note removed.');
    }

    /** The coordinator's check: a letter of intent, or NIMR's part in a partner bid, cleared and sent to the PI. */
    public function clear(Request $request, Proposal $proposal)
    {
        $this->authorize('coordinate', $proposal);
        $data = $request->validate(['note' => 'nullable|string|max:3000']);

        return $this->run(fn () => $this->flow->clearByGmu($proposal, auth()->user(), $data['note'] ?? null),
            'Cleared and sent to ' . ($proposal->leadPi?->name ?? 'the PI') . ', with the pack to download.');
    }

    /** The donor's answer to a letter of intent: invited to a full proposal, or not. */
    public function letterOfIntentAnswer(Request $request, Proposal $proposal)
    {
        $this->authorize('prepare', $proposal);
        $data = $request->validate(['answer' => 'required|in:invited,not_invited']);

        return $this->run(fn () => $this->flow->recordLetterOfIntentAnswer($proposal, $data['answer'] === 'invited', auth()->user()),
            $data['answer'] === 'invited' ? 'Recorded. The team is told to write the full proposal.' : 'Recorded. The team is told the donor did not invite a full proposal.');
    }

    private function run(callable $step, string $done)
    {
        try {
            $step();
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $done);
    }
}
