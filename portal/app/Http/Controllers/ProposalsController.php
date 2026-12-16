<?php

namespace App\Http\Controllers;

use App\Models\Proposal;
use App\Models\FundingCall;
use App\Models\ProposalTeamMember;
use App\Models\User;
use App\Services\DonorProposals;
use App\Services\Notifier;
use RuntimeException;
use Illuminate\Http\Request;

class ProposalsController extends Controller
{
    /** The list's filters (the owner's design): each groups the statuses it shows. */
    public const STAGES = [
        'development' => ['concept', 'under_development'],
        'review'      => ['internal_review'],
        'clearance'   => ['approved'],
        'donor'       => ['submitted'],
        'decided'     => ['awarded', 'declined', 'withdrawn'],
    ];

    public function index(Request $request)
    {
        $this->authorize('viewAny', Proposal::class);

        $user = auth()->user();

        // GMU officers see the whole pipeline; researchers see the proposals they are
        // actually on (finding C4). Reviewers find theirs under "Reviews for you".
        $visible = function () use ($user) {
            $q = Proposal::query();
            if ($user->isLegalOfficer()) {
                return $q->where('status', 'awarded'); // Legal comes in once the grant is won
            }
            if (! $user->isGmuStaff()) {
                $q->where(function ($q) use ($user) {
                    $q->where('lead_pi_id', $user->id)
                      ->orWhere('assigned_officer_id', $user->id)
                      ->orWhereHas('teamMembers', fn($t) => $t->where('user_id', $user->id));
                });
            }

            return $q;
        };

        $counts = ['all' => $visible()->count()];
        foreach (self::STAGES as $key => $statuses) {
            $counts[$key] = $visible()->whereIn('status', $statuses)->count();
        }

        $query = $visible()->with('fundingCall.donor', 'leadPi', 'assignedOfficer', 'approvals')
            ->withCount([
                'reviews',
                'reviews as approved_reviews_count' => fn ($q) => $q->where('status', 'approved')->whereIn('review_type', array_keys(\App\Models\Proposal::TRACKS)),
            ]);

        if (isset(self::STAGES[$request->stage])) {
            $query->whereIn('status', self::STAGES[$request->stage]);
        } elseif ($request->status) {
            $query->where('status', $request->status);
        }

        if ($request->funding_call_id) {
            $query->where('funding_call_id', $request->funding_call_id);
        }

        if ($request->search) {
            $query->where(function ($q) use ($request) {
                $q->where('title', 'like', "%{$request->search}%")
                  ->orWhereHas('leadPi', fn ($p) => $p->where('name', 'like', "%{$request->search}%"));
            });
        }

        $proposals = $query->orderBy('created_at', 'desc')->paginate(15)->withQueryString();
        $call = $request->funding_call_id ? FundingCall::find($request->funding_call_id) : null;

        return view('proposals.index', compact('proposals', 'counts', 'call'));
    }

    public function create(Request $request)
    {
        $this->authorize('create', Proposal::class);

        $calls = FundingCall::where('status', 'open')->orderBy('deadline')->get();
        $pis   = User::whereHas('role', fn($q) => $q->whereIn('name', ['pi', 'research_scientist']))
            ->where('is_active', true)->orderBy('name')->get();

        $selectedCall = $request->funding_call_id
            ? FundingCall::find($request->funding_call_id)
            : null;

        return view('proposals.create', compact('calls', 'pis', 'selectedCall'));
    }

    public function store(Request $request)
    {
        $this->authorize('create', Proposal::class);

        $data = $request->validate([
            'funding_call_id'       => 'required|exists:funding_calls,id',
            'lead_pi_id'            => 'required|exists:users,id',
            'title'                 => 'required|string|max:255',
            'abstract'              => 'nullable|string',
            'initiation_type'       => 'required|in:gmu_initiated,researcher_initiated',
            'target_submission_date'=> 'nullable|date',
            'requested_budget'      => 'nullable|numeric|min:0',
            'currency'              => 'required|string|max:10',
        ]);

        // A new proposal starts with the team; every later step is a button on its page.
        $data['status'] = 'concept';
        $data['assigned_officer_id'] = auth()->user()->isGmuStaff() ? auth()->id() : null;

        $proposal = Proposal::create($data);

        app(DonorProposals::class)->openTracks($proposal);

        return redirect()->route('proposals.show', $proposal)
            ->with('success', 'Proposal registered successfully.');
    }

    public function show(Proposal $proposal)
    {
        $this->authorize('view', $proposal);

        // A named reviewer reads their own page, where they see only their own review
        // (the owner, 16 Dec 2026), unless they run the pipeline or approve.
        $viewer = auth()->user();
        $onTheTeam = $proposal->lead_pi_id === $viewer->id || $proposal->teamMembers()->where('user_id', $viewer->id)->exists();
        if (! $onTheTeam && ! $viewer->hasAnyRole(['coordinator', 'planning_officer', 'drcp', 'dg'])
            && ($proposal->trackFor($viewer) || $proposal->reviewEntries()->where('author_id', $viewer->id)->exists())) {
            return redirect()->route('proposal-reviews.show', $proposal);
        }

        $proposal->load([
            'fundingCall.donor', 'leadPi', 'assignedOfficer', 'teamMembers.user', 'teamNoteBy', 'forwardDraftBy', 'sentToPiBy',
            'reviews.reviewer', 'documents.uploadedBy', 'documents.teamMember', 'award', 'approvals.decidedBy',
            'reviewEntries.author', 'forwards.sentBy', 'forwards.entries',
        ]);

        $user = auth()->user();

        // The team reads only what the coordinator forwarded; GMU, the reviewers and the
        // approvers read the reviews as written.
        $onTeam = $proposal->lead_pi_id === $user->id || $proposal->teamMembers->contains('user_id', $user->id);
        // Both reviews as written: the coordinator, the planning officer, the DRCP and the DG.
        $seesReviews = $user->hasAnyRole(['coordinator', 'planning_officer', 'drcp', 'dg']);

        // The coordinator names the reviewers: a scientist and a finance officer, never the team.
        $reviewerChoices = $user->can('coordinate', $proposal)
            ? collect(array_keys(Proposal::TRACKS))->mapWithKeys(fn ($t) => [$t => app(DonorProposals::class)->reviewerCandidates($proposal, $t)])
            : collect();
        $reviewDue = $proposal->isWithGmu() ? app(DonorProposals::class)->reviewDueDate($proposal) : null;

        $awaitingApproval = $proposal->awaitingApprovalAt();
        $canApproveDrcp   = $user->can('approveAt', [$proposal, 'drcp']);
        $canApproveDg     = $user->can('approveAt', [$proposal, 'dg']);

        $canManage     = $user->can('manageDocuments', $proposal);
        $canTeam       = $user->can('manageTeam', $proposal);
        $documentTypes = ProposalDocumentsController::TYPES;

        // Colleagues who could join: those interested in the call first, with what they
        // wrote, then any other staff. Each shows how many live proposals they are on,
        // so the PI and GMU can see who is already stretched.
        $candidates = collect();
        if ($canTeam) {
            $taken = $proposal->teamMembers->pluck('user_id')->push($proposal->lead_pi_id)->all();
            $interests = $proposal->fundingCall
                ? $proposal->fundingCall->interests()->with('user')->whereNotIn('user_id', $taken)->get()->keyBy('user_id')
                : collect();
            $load = ProposalTeamMember::whereHas('proposal', fn ($q) => $q->whereNotIn('status', ['awarded', 'declined', 'withdrawn'])->where('id', '!=', $proposal->id))
                ->selectRaw('user_id, count(*) as total')->groupBy('user_id')->pluck('total', 'user_id');
            $leads = Proposal::whereNotIn('status', ['awarded', 'declined', 'withdrawn'])->where('id', '!=', $proposal->id)
                ->selectRaw('lead_pi_id, count(*) as total')->groupBy('lead_pi_id')->pluck('total', 'lead_pi_id');
            $years = $proposal->fundingCall?->junior_max_years;

            // Any active staff, finance and office staff included (the owner, 16 Dec 2026).
            $candidates = User::with('role')->whereHas('role', fn ($q) => $q->where('name', '!=', \App\Models\Role::ADMIN))
                ->where('is_active', true)->whereNotIn('id', $taken)->orderBy('name')->get()
                ->map(fn (User $u) => [
                    'user'     => $u,
                    'interest' => $interests->get($u->id),
                    'load'     => (int) ($load[$u->id] ?? 0) + (int) ($leads[$u->id] ?? 0),
                    'junior'   => $years ? $u->withinServiceLimit($years) : null,
                ])
                // Those who would join a team first, then those who wanted to lead, then everyone else.
                ->sortBy(fn ($c) => [$c['interest'] ? ($c['interest']->wouldLead() ? 1 : 0) : 2, $c['user']->name])->values();
        }

        return view('proposals.show', compact(
            'proposal', 'reviewerChoices', 'reviewDue', 'canManage', 'canTeam', 'documentTypes', 'candidates',
            'awaitingApproval', 'canApproveDrcp', 'canApproveDg', 'onTeam', 'seesReviews'
        ));
    }

    public function edit(Proposal $proposal)
    {
        $this->authorize('update', $proposal);

        $calls = FundingCall::where('status', 'open')->orWhere('id', $proposal->funding_call_id)->orderBy('deadline')->get();
        $pis   = User::whereHas('role', fn($q) => $q->whereIn('name', ['pi', 'research_scientist']))
            ->where('is_active', true)->orderBy('name')->get();
        $officers = User::whereHas('role', fn($q) => $q->whereIn('name', ['coordinator', 'planning_officer']))
            ->where('is_active', true)->orderBy('name')->get();

        return view('proposals.edit', compact('proposal', 'calls', 'pis', 'officers'));
    }

    public function update(Request $request, Proposal $proposal)
    {
        $this->authorize('update', $proposal);

        $data = $request->validate([
            'funding_call_id'       => 'required|exists:funding_calls,id',
            'lead_pi_id'            => 'required|exists:users,id',
            'title'                 => 'required|string|max:255',
            'abstract'              => 'nullable|string',
            'initiation_type'       => 'required|in:gmu_initiated,researcher_initiated',
            // Stages up to the DG's approval move only by the buttons on the proposal page.
            'status'                => [auth()->user()->can('prepare', $proposal) ? 'sometimes' : 'prohibited', 'in:' . implode(',', $proposal->stageChoices())],
            'target_submission_date'=> 'nullable|date',
            'submitted_at'          => 'nullable|date',
            'outcome_date'          => 'nullable|date',
            'outcome_notes'         => 'nullable|string',
            'requested_budget'      => 'nullable|numeric|min:0',
            'currency'              => 'required|string|max:10',
            'assigned_officer_id'   => 'nullable|exists:users,id',
        ]);

        if (! auth()->user()->can('prepare', $proposal)) {
            // The PI keeps their proposal's call, lead and GMU officer; GMU sets those.
            unset($data['funding_call_id'], $data['lead_pi_id'], $data['assigned_officer_id'], $data['submitted_at'], $data['outcome_date'], $data['outcome_notes']);
        }

        $previousStatus = $proposal->status;

        $proposal->update($data);

        if ($previousStatus !== $proposal->status) {
            app(Notifier::class)->proposalStatusChanged($proposal, $previousStatus, $proposal->status);
        }

        return redirect()->route('proposals.show', $proposal)
            ->with('success', 'Proposal updated successfully.');
    }

    public function destroy(Proposal $proposal)
    {
        $this->authorize('delete', $proposal);

        $proposal->delete();
        return redirect()->route('proposals.index')
            ->with('success', 'Proposal removed.');
    }

}
