<?php

namespace App\Http\Controllers;

use App\Models\Proposal;
use App\Models\ProposalReview;
use App\Models\ProposalReviewEntry;
use App\Models\User;
use App\Services\DonorProposals;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * The reviewers' own pages for donor proposals (the owner, 16 Dec 2026): a scientist on
 * the technical review and the finance officer on the budget, each named by the GMU
 * coordinator. One list ("Reviews for you") and one review page: the call in a few lines,
 * the team, the latest versions (the budget first for finance), what changed, and the
 * decision. Each reviewer sees only their own review; the coordinator sees both.
 */
class ProposalReviewsController extends Controller
{
    public function __construct(private DonorProposals $flow) {}

    public function index(Request $request)
    {
        $user = $request->user();

        $todo = ProposalReview::with(['proposal.fundingCall.donor', 'proposal.leadPi'])
            ->where('reviewer_id', $user->id)->where('status', 'pending')
            ->whereIn('review_type', array_keys(Proposal::TRACKS))
            ->whereHas('proposal', fn ($q) => $q->where('status', 'internal_review'))
            ->get()->sortBy(fn ($r) => $r->due_on?->timestamp ?? PHP_INT_MAX)->values();

        $done = ProposalReviewEntry::with(['proposal.fundingCall.donor', 'proposal.leadPi'])
            ->where('author_id', $user->id)->whereIn('source', array_keys(Proposal::TRACKS))
            ->latest('id')->get();

        return view('proposals.reviews-index', compact('todo', 'done'));
    }

    public function show(Request $request, Proposal $proposal)
    {
        $user = $request->user();
        $this->authorize('view', $proposal);

        $review = $proposal->trackFor($user);
        $mine = $proposal->reviewEntries()->with('forward')->where('author_id', $user->id)
            ->whereIn('source', array_keys(Proposal::TRACKS))->orderByDesc('round')->get();
        abort_if(! $review && $mine->isEmpty(), 403);

        $proposal->load(['fundingCall.donor', 'leadPi', 'teamMembers.user', 'documents.uploadedBy', 'documents.teamMember']);

        // The latest version of each document; for the budget review, the budget first.
        $track = $review?->review_type ?? $mine->first()->source;
        $order = $track === 'budget' ? ['budget', 'budget_narrative', 'full_proposal'] : ['full_proposal', 'concept_note', 'budget', 'budget_narrative'];
        $latest = $proposal->documents->sortByDesc('version')
            ->unique(fn ($d) => $d->document_type . '|' . $d->proposal_team_member_id)
            ->sortBy(fn ($d) => [array_search($d->document_type, $order, true) === false ? 99 : array_search($d->document_type, $order, true), $d->title])
            ->values();

        $round = max(1, (int) $proposal->review_round);
        $current = $mine->firstWhere('round', $round);
        $earlier = $mine->where('round', '<', $round)->first();
        $locked = $current?->proposal_forward_id !== null;
        $canFile = $user->can('review', $proposal) && ! $locked;

        return view('proposals.review', compact('proposal', 'review', 'track', 'latest', 'round', 'current', 'earlier', 'locked', 'canFile'));
    }

    public function store(Request $request, Proposal $proposal)
    {
        $this->authorize('review', $proposal);

        $data = $request->validate([
            'decision' => 'required|in:approved,needs_revision,rejected',
            'comments' => 'nullable|required_unless:decision,approved|string|max:6000',
        ], ['comments.required_unless' => 'Say what the team should change, or why you don’t support it.']);

        try {
            $this->flow->recordReview($proposal, $request->user(), $data['decision'], $data['comments'] ?? null);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('proposal-reviews.show', $proposal)
            ->with('success', 'Your review is filed. It has gone to the GMU coordinator, who passes the comments to the team. You can change it until she forwards it.');
    }

    public function decline(Request $request, Proposal $proposal)
    {
        $this->authorize('review', $proposal);

        $data = $request->validate(['reason' => 'required|string|max:500'], ['reason.required' => 'Say briefly why you can’t review it.']);

        try {
            $this->flow->declineReview($proposal, $request->user(), $data['reason']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('proposal-reviews.index')
            ->with('success', 'The GMU coordinator has been told you can’t review it, and will name someone else.');
    }

    /** The coordinator names (or changes) the reviewer for a track during the review. */
    public function assign(Request $request, Proposal $proposal)
    {
        $this->authorize('coordinate', $proposal);

        $data = $request->validate([
            'track'       => 'required|in:' . implode(',', array_keys(Proposal::TRACKS)),
            'reviewer_id' => 'required|integer',
        ]);

        try {
            $review = $this->flow->assignReviewer($proposal, $data['track'], (int) $data['reviewer_id'], $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $review->reviewer->name . ' is named for the ' . strtolower($review->trackName()) . ' and has been told by email.');
    }
}
