<?php

namespace App\Http\Controllers;

use App\Models\FundingCall;
use App\Models\Donor;
use App\Models\CallInterest;
use App\Support\UploadRules;
use App\Support\GrantFiles;
use App\Services\DonorProposals;
use App\Services\DonorCalls;
use App\Support\CallDates;
use Illuminate\Http\Request;

class CallsController extends Controller
{

    public function index(Request $request)
    {
        $this->authorize('viewAny', FundingCall::class);

        // Drafts, and open calls before their opening date, are GMU's only (FundingCallPolicy::view); the list follows the same rule.
        $visible = fn () => FundingCall::query()
            ->when(! auth()->user()->can('create', FundingCall::class), fn ($q) => $q->where('status', '!=', 'draft')
                ->where(fn ($q) => $q->whereNull('open_date')->orWhereDate('open_date', '<=', today())->orWhere('status', '!=', 'open')));

        $closingSoon = fn ($q) => $q->where('status', 'open')->whereDate('deadline', '>=', today())->whereDate('deadline', '<=', today()->addDays(30));
        $past        = fn ($q) => $q->whereIn('status', ['closed', 'archived']);

        $counts = [
            'all'          => $visible()->count(),
            'open'         => $visible()->where('status', 'open')->count(),
            'closing_soon' => $closingSoon($visible())->count(),
            'past'         => $past($visible())->count(),
        ];

        $query = $visible()->with('donor', 'postedBy')
            ->withCount('interests', 'proposals');

        match ($request->filter) {
            'open'         => $query->where('status', 'open'),
            'closing_soon' => $closingSoon($query),
            'past'         => $past($query),
            default        => $request->status ? $query->where('status', $request->status) : null,
        };

        if ($request->search) {
            $query->where(function ($q) use ($request) {
                $q->where('title', 'like', "%{$request->search}%")
                  ->orWhere('theme', 'like', "%{$request->search}%")
                  ->orWhere('solicitation_number', 'like', "%{$request->search}%")
                  ->orWhereHas('donor', fn ($d) => $d->where('name', 'like', "%{$request->search}%")->orWhere('acronym', 'like', "%{$request->search}%"));
            });
        }

        if ($request->donor_id) {
            $query->where('donor_id', $request->donor_id);
        }

        $calls  = $query->orderBy('deadline')->paginate(15)->withQueryString();
        $donors = Donor::orderBy('name')->get();

        return view('calls.index', compact('calls', 'donors', 'counts'));
    }

    public function create()
    {
        $this->authorize('create', FundingCall::class);

        $donors = Donor::orderBy('name')->get();
        return view('calls.create', compact('donors'));
    }

    public function store(Request $request)
    {
        $this->authorize('create', FundingCall::class);

        $data = $request->validate($this->rules() + ['deadline' => 'required|date|after:today']);
        if ($error = $this->datesError($data)) {
            return back()->withInput()->withErrors($error);
        }
        $data['required_documents'] = array_values($data['required_documents'] ?? []);

        $data['posted_by'] = auth()->id();

        if ($request->hasFile('call_document')) {
            $data['call_document'] = GrantFiles::store($request->file('call_document'), 'call-documents');
        }

        $call = FundingCall::create($data);

        // Staff hear of a call the day it opens: now, or on its opening date (gmu:donor-call-notices).
        $told = app(DonorCalls::class)->announceIfLive($call);

        return redirect()->route('calls.show', $call)->with('success', match (true) {
            $told => 'Call posted. All staff have been told by email.',
            $call->status === 'open' => 'Call posted. Staff will see it and be told on ' . $call->open_date->format('j M Y') . ', its opening date.',
            default => 'Call saved as a draft. Only GMU can see it.',
        });
    }

    /** Suggested dates for every step, counted back from the donor's deadline (the posting form's button). */
    public function suggestDates(Request $request)
    {
        $this->authorize('create', FundingCall::class);

        $data = $request->validate(['open_date' => 'nullable|date', 'deadline' => 'required|date']);
        $start = isset($data['open_date']) && $data['open_date'] > today()->toDateString() ? $data['open_date'] : today();

        return response()->json(['dates' => CallDates::suggest($start, $data['deadline'])]);
    }

    /** The posting form's rules, shared by Post and Edit. */
    private function rules(): array
    {
        return [
            'title'               => 'required|string|max:255',
            'donor_id'            => 'required|exists:donors,id',
            'description'         => 'nullable|string',
            'theme'               => 'nullable|string|max:255',
            'eligibility'         => 'nullable|string',
            'solicitation_number' => 'nullable|string|max:100',
            'estimated_budget'    => 'nullable|numeric|min:0',
            'currency'            => 'required|string|max:10',
            'open_date'           => 'nullable|date',
            'deadline'            => 'required|date',
            'interest_deadline'   => 'required|date|before_or_equal:deadline',
            'team_due'            => 'nullable|date|before_or_equal:deadline',
            'draft_due'           => 'nullable|date|before_or_equal:deadline',
            'review_due'          => 'nullable|date|before_or_equal:deadline',
            'drcp_due'            => 'nullable|date|before_or_equal:deadline',
            'dg_due'              => 'nullable|date|before_or_equal:deadline',
            'initiation_type'     => 'required|in:gmu_posted,researcher_initiated',
            'status'              => 'required|in:draft,open,closed,archived',
            'call_document'       => UploadRules::office(),
            'proposals_allowed'   => 'required|integer|min:1|max:20',
            'junior_max_years'    => 'nullable|integer|min:1|max:40',
            'required_documents'  => 'nullable|array',
            'required_documents.*' => 'in:' . implode(',', array_keys(ProposalDocumentsController::TYPES)),
        ];
    }

    /** The step dates must run in order, from the opening date to the donor's deadline. */
    private function datesError(array $data): ?array
    {
        if (! empty($data['open_date']) && $data['interest_deadline'] < $data['open_date']) {
            return ['interest_deadline' => 'The interest deadline must be on or after the day the call opens.'];
        }

        $previous = null;
        foreach (CallDates::STEPS as $field => [$label]) {
            if (empty($data[$field])) {
                continue;
            }
            if ($previous && $data[$field] < $data[$previous[0]]) {
                return [$field => $label . ' must be on or after ' . lcfirst($previous[1]) . '.'];
            }
            $previous = [$field, $label];
        }

        return null;
    }
    public function show(FundingCall $call)
    {
        $this->authorize('view', $call);

        $call->load('donor', 'postedBy', 'proposals.leadPi');

        // Expressions of interest name colleagues and their motivations; only
        // the GMU sees the full list, everyone else sees their own.
        $canSeeInterests = auth()->user()->can('viewInterests', $call);
        $call->setRelation('interests', $canSeeInterests
            ? $call->interests()->with('user')->get()
            : $call->interests()->with('user')->where('user_id', auth()->id())->get());

        $userInterest = $call->interests->firstWhere('user_id', auth()->id());

        return view('calls.show', compact('call', 'userInterest', 'canSeeInterests'));
    }

    public function edit(FundingCall $call)
    {
        $this->authorize('update', $call);

        $donors = Donor::orderBy('name')->get();
        return view('calls.edit', compact('call', 'donors'));
    }

    public function update(Request $request, FundingCall $call)
    {
        $this->authorize('update', $call);

        $data = $request->validate($this->rules());
        if ($error = $this->datesError($data)) {
            return back()->withInput()->withErrors($error);
        }
        $data['required_documents'] = array_values($data['required_documents'] ?? []);

        // Once staff have been told, the interest deadline can only move later (the owner, 15 Dec 2026).
        if ($call->announced_at && $call->interest_deadline && $data['interest_deadline'] < $call->interest_deadline->toDateString()) {
            return back()->withInput()->withErrors(['interest_deadline' => 'Staff have been told interest closes on ' . $call->interest_deadline->format('j M Y') . '. You can extend it, but not bring it forward.']);
        }

        // A call can't allow fewer proposals than PIs already selected.
        $selected = $call->interests()->where('status', 'selected')->count();
        if ($data['proposals_allowed'] < $selected) {
            return back()->withInput()->withErrors(['proposals_allowed' => $selected . ' PIs are already selected on this call, so it must allow at least ' . $selected . '.']);
        }

        if ($request->hasFile('call_document')) {
            $data['call_document'] = GrantFiles::replace($request->file('call_document'), 'call-documents', $call->call_document);
        }

        // A new interest deadline starts its reminders again.
        if (isset($data['interest_deadline']) && $data['interest_deadline'] !== $call->interest_deadline?->toDateString()) {
            $data['interest_reminded_days'] = null;
        }

        $call->fill($data);
        $changed = array_keys($call->getDirty());
        $call->save();

        $calls = app(DonorCalls::class);
        $told = $calls->announceIfLive($call) ? -1 : $calls->changed($call, $changed);

        return redirect()->route('calls.show', $call)->with('success', match (true) {
            $told === -1 => 'Call updated and open. All staff have been told by email.',
            $told > 0 => 'Call updated. ' . ($call->interestOpen() ? 'All staff have' : 'Those interested have') . ' been told what changed.',
            default => 'Call updated.',
        });
    }
    public function destroy(FundingCall $call)
    {
        $this->authorize('delete', $call);

        $call->delete();
        return redirect()->route('calls.index')
            ->with('success', 'Funding call removed.');
    }

    /** The call document itself — readable by anyone who may see the call. */
    public function downloadDocument(FundingCall $call)
    {
        $this->authorize('view', $call);

        return GrantFiles::download($call->call_document);
    }

    public function expressInterest(Request $request, FundingCall $call)
    {
        $this->authorize('expressInterest', $call);

        // Lead it as PI, or join a team with what they would bring (the owner, 16 Dec 2026).
        $data = $request->validate([
            'capacity'             => 'required|in:lead,join',
            'contributions'        => 'required_if:capacity,join|array',
            'contributions.*'      => 'in:' . implode(',', array_keys(CallInterest::CONTRIBUTIONS)),
            'motivation'           => 'required|string|min:50',
            'relevant_experience'  => 'required|string|min:30',
        ], [
            'capacity.required'         => 'Say whether you would lead it as PI or join a team.',
            'contributions.required_if' => 'Tick at least one thing you would bring to a team.',
        ]);

        $existing = CallInterest::where(['funding_call_id' => $call->id, 'user_id' => auth()->id()])->first();
        if ($existing && $existing->status !== 'pending') {
            return redirect()->route('calls.show', $call)->with('error', 'GMU has already selected you on this call.');
        }

        $interest = CallInterest::updateOrCreate(
            ['funding_call_id' => $call->id, 'user_id' => auth()->id()],
            [
                'capacity'            => $data['capacity'],
                'contributions'       => $data['capacity'] === 'join' ? array_values($data['contributions'] ?? []) : null,
                'motivation'          => $data['motivation'],
                'relevant_experience' => $data['relevant_experience'],
                'status'              => 'pending',
            ]
        );

        app(DonorProposals::class)->interestSent($interest->load('user', 'fundingCall'), $existing === null);

        return redirect()->route('calls.show', $call)->with('success', match (true) {
            (bool) $existing => 'Your interest is updated.',
            $interest->wouldLead() => 'Your interest has gone to GMU. The coordinator selects the PI from those who would lead; if a PI chooses you for their team instead, you will hear by email.',
            default => 'Your interest has gone to GMU. The PI selected sees you first when choosing their team; if they choose you, you will hear by email.',
        });
    }

    /** The coordinator selects the PIs: each leads a new proposal on the call. */
    public function selectTeam(Request $request, FundingCall $call)
    {
        $this->authorize('selectTeam', $call);

        $data = $request->validate([
            'selected_user_ids'   => 'required|array|min:1',
            'selected_user_ids.*' => 'integer|exists:users,id',
            'gmu_notes'           => 'nullable|string|max:2000',
            'pick_reason'         => 'nullable|string|max:2000',
        ], ['selected_user_ids.required' => 'Tick at least one person to lead a proposal.']);

        try {
            $proposals = app(DonorProposals::class)->selectPis($call, array_map('intval', $data['selected_user_ids']), $data['gmu_notes'] ?? null, auth()->user(), $data['pick_reason'] ?? null);
        } catch (\RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $n = count($proposals);

        return redirect()->route('calls.show', $call)
            ->with('success', $n === 0 ? 'Nobody new was selected.' : ($n === 1 ? 'Selected. Their proposal is open and they have been told by email.' : $n . ' PIs selected. Each has a proposal open and has been told by email.'));
    }
}
