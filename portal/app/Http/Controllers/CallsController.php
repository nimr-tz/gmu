<?php

namespace App\Http\Controllers;

use App\Models\FundingCall;
use App\Models\Donor;
use App\Models\CallInterest;
use App\Support\UploadRules;
use App\Support\GrantFiles;
use App\Services\DonorProposals;
use App\Services\Notifier;
use Illuminate\Http\Request;

class CallsController extends Controller
{

    public function index(Request $request)
    {
        $this->authorize('viewAny', FundingCall::class);

        // Drafts are GMU's until they open (FundingCallPolicy::view); the list follows the same rule.
        $visible = fn () => FundingCall::query()
            ->when(! auth()->user()->can('create', FundingCall::class), fn ($q) => $q->where('status', '!=', 'draft'));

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

        $data = $request->validate([
            'title'               => 'required|string|max:255',
            'donor_id'            => 'required|exists:donors,id',
            'description'         => 'nullable|string',
            'theme'               => 'nullable|string|max:255',
            'eligibility'         => 'nullable|string',
            'solicitation_number' => 'nullable|string|max:100',
            'estimated_budget'    => 'nullable|numeric|min:0',
            'currency'            => 'required|string|max:10',
            'open_date'           => 'nullable|date',
            'deadline'            => 'required|date|after:today',
            'initiation_type'     => 'required|in:gmu_posted,researcher_initiated',
            'status'              => 'required|in:draft,open,closed,archived',
            'call_document'       => UploadRules::office(),
            'proposals_allowed'   => 'required|integer|min:1|max:20',
            'junior_max_years'    => 'nullable|integer|min:1|max:40',
        ]);

        $data['posted_by'] = auth()->id();

        if ($request->hasFile('call_document')) {
            $data['call_document'] = GrantFiles::store($request->file('call_document'), 'call-documents');
        }

        $call = FundingCall::create($data);

        // Researchers only hear about a call once it is actually open.
        if ($call->status === 'open') {
            app(Notifier::class)->callPosted($call->load('donor'));
        }

        return redirect()->route('calls.index')
            ->with('success', 'Funding call posted successfully.');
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

        $data = $request->validate([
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
            'initiation_type'     => 'required|in:gmu_posted,researcher_initiated',
            'status'              => 'required|in:draft,open,closed,archived',
            'call_document'       => UploadRules::office(),
            'proposals_allowed'   => 'required|integer|min:1|max:20',
            'junior_max_years'    => 'nullable|integer|min:1|max:40',
        ]);

        // A call can't allow fewer proposals than PIs already selected.
        $selected = $call->interests()->where('status', 'selected')->count();
        if ($data['proposals_allowed'] < $selected) {
            return back()->withInput()->withErrors(['proposals_allowed' => $selected . ' PIs are already selected on this call, so it must allow at least ' . $selected . '.']);
        }

        if ($request->hasFile('call_document')) {
            $data['call_document'] = GrantFiles::replace($request->file('call_document'), 'call-documents', $call->call_document);
        }

        $call->update($data);

        return redirect()->route('calls.show', $call)
            ->with('success', 'Funding call updated successfully.');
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

        $request->validate([
            'motivation'           => 'required|string|min:50',
            'relevant_experience'  => 'required|string|min:30',
        ]);

        $existing = CallInterest::where(['funding_call_id' => $call->id, 'user_id' => auth()->id()])->first();
        if ($existing && $existing->status !== 'pending') {
            return redirect()->route('calls.show', $call)->with('error', 'GMU has already selected you on this call.');
        }

        $interest = CallInterest::updateOrCreate(
            ['funding_call_id' => $call->id, 'user_id' => auth()->id()],
            [
                'motivation'          => $request->motivation,
                'relevant_experience' => $request->relevant_experience,
                'status'              => 'pending',
            ]
        );

        app(DonorProposals::class)->interestSent($interest->load('user', 'fundingCall'), $existing === null);

        return redirect()->route('calls.show', $call)
            ->with('success', $existing ? 'Your interest is updated.' : 'Your interest has gone to GMU. The coordinator selects the PI; if a PI chooses you for their team, you will hear by email.');
    }

    /** The coordinator selects the PIs: each leads a new proposal on the call. */
    public function selectTeam(Request $request, FundingCall $call)
    {
        $this->authorize('selectTeam', $call);

        $data = $request->validate([
            'selected_user_ids'   => 'required|array|min:1',
            'selected_user_ids.*' => 'integer|exists:users,id',
            'gmu_notes'           => 'nullable|string|max:2000',
        ], ['selected_user_ids.required' => 'Tick at least one person to lead a proposal.']);

        try {
            $proposals = app(DonorProposals::class)->selectPis($call, array_map('intval', $data['selected_user_ids']), $data['gmu_notes'] ?? null, auth()->user());
        } catch (\RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $n = count($proposals);

        return redirect()->route('calls.show', $call)
            ->with('success', $n === 0 ? 'Nobody new was selected.' : ($n === 1 ? 'Selected. Their proposal is open and they have been told by email.' : $n . ' PIs selected. Each has a proposal open and has been told by email.'));
    }
}
