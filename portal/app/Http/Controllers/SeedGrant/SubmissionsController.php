<?php

namespace App\Http\Controllers\SeedGrant;

use App\Http\Controllers\Controller;
use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Models\Seed\SeedReviewerAssignment;
use App\Models\Seed\SeedScreening;
use App\Models\User;
use App\Services\SeedGrant\Workflow;
use App\Support\GrantFiles;
use App\Support\SeedGrant;
use App\Support\UploadRules;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;

/** GMU's side: screening, reviewers, round decisions and the agreement. */
class SubmissionsController extends Controller implements HasMiddleware
{
    /** Filters on the submissions list: label => statuses. */
    public const FILTERS = [
        'action'     => ['Needs GMU', [SeedGrant::SUBMITTED, SeedGrant::SCREENED, SeedGrant::PROPOSAL_SUBMITTED, SeedGrant::APPROVED, SeedGrant::AGREEMENT_ACCEPTED]],
        'review'     => ['With reviewers', [SeedGrant::CONCEPT_REVIEW, SeedGrant::PROPOSAL_REVIEW]],
        'applicants' => ['With applicants', [SeedGrant::DRAFT, SeedGrant::CONCEPT_REVISION, SeedGrant::SHORTLISTED, SeedGrant::PROPOSAL_REVISION, SeedGrant::AGREEMENT_ISSUED]],
        'approval'   => ['In approval', [SeedGrant::RECOMMENDED, SeedGrant::WITH_DRCP, SeedGrant::WITH_DG]],
        'awarded'    => ['Awarded', [SeedGrant::AWARDED]],
        'closed'     => ['Closed', SeedGrant::CLOSED_STATUSES],
    ];

    public function __construct(private Workflow $workflow) {}

    public static function middleware(): array
    {
        return [new Middleware('can:manage-seed-grants')];
    }

    public function index(Request $request)
    {
        $this->workflow->releaseOverdue();
        // ?call=all shows every call at once, grouped by call; otherwise one call.
        $all = $request->query('call') === 'all';
        $call = $all ? null : \App\Support\CallPicker::pick($request, self::FILTERS['action'][1]);
        if (! $all && ! $call) {
            return redirect()->route('seed.calls.index');
        }

        $filter = $request->query('filter');
        $search = trim((string) $request->query('q', ''));

        $query = $this->scoped($call, $filter, $search)->with(['pi', 'budgetItems', 'rounds.reviews', 'assignments', 'call']);
        $needs = "case when status in ('" . implode("','", self::FILTERS['action'][1]) . "') then 0 else 1 end";
        // Grouped by call (newest first) when showing all; within a call, what needs GMU first, then the latest activity.
        $query->when($all, fn ($q) => $q->orderByDesc('seed_call_id'))->orderByRaw($needs)->latest('updated_at');

        $counts = SeedApplication::when($call, fn ($q) => $q->where('seed_call_id', $call->id))
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('seed.submissions-index', [
            'call'         => $call,
            'all'          => $all,
            'applications' => $query->paginate(25)->withQueryString(),
            'filter'       => $filter,
            'search'       => $search,
            'counts'       => $counts,
            'calls'        => \App\Support\CallPicker::options(),
        ]);
    }

    /** The submissions as a spreadsheet (CSV): one call, or every call. */
    public function export(Request $request)
    {
        $all = $request->query('call', 'all') === 'all';
        $call = $all ? null : SeedCall::findOrFail($request->query('call'));

        $rows = $this->scoped($call, $request->query('filter'), trim((string) $request->query('q', '')))
            ->with(['pi', 'budgetItems', 'rounds.reviews', 'call'])
            ->orderByDesc('seed_call_id')->orderBy('reference')->get();

        $name = 'submissions-' . ($call ? $call->code : 'all-calls') . '-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads the file as UTF-8
            fputcsv($out, ['Call code', 'Call', 'Reference', 'Title', 'Lead applicant', 'Centre', 'Status', 'Stage',
                'Concept submitted', 'Proposal submitted', 'Requested (TZS)', 'Concept note mean score', 'Mentorship mark (GMU)', 'Concept note total', 'Full proposal mean score', 'Approved (TZS)', 'Last activity']);
            foreach ($rows as $a) {
                $means = $a->meanScores();
                $score = $a->conceptScore();
                fputcsv($out, [
                    $a->call->code, $a->call->title, $a->reference, $a->title, $a->pi->name, $a->pi->research_center,
                    $a->statusLabel(), $a->stage() === 'proposal' ? 'Full proposal' : 'Concept note',
                    $a->concept_submitted_at?->format('Y-m-d H:i'), $a->proposal_submitted_at?->format('Y-m-d H:i'),
                    $a->requestedAmount(), $score['reviewers'] ?? '', $score['development'] ?? '', $score['total'] ?? '', $means['total'] ?? '', $a->approved_amount ?? '', $a->updated_at->format('Y-m-d H:i'),
                ]);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Submissions in a call (or every call), filtered as the list is. Drafts stay with applicants unless asked for. */
    private function scoped(?SeedCall $call, ?string $filter, string $search)
    {
        $query = SeedApplication::query()->when($call, fn ($q) => $q->where('seed_call_id', $call->id));

        if ($filter && isset(self::FILTERS[$filter])) {
            $query->whereIn('status', self::FILTERS[$filter][1]);
        } else {
            // Drafts are the applicant's business until submitted.
            $query->where('status', '!=', SeedGrant::DRAFT);
        }
        if ($search !== '') {
            $query->where(fn ($q) => $q->where('reference', 'like', "%{$search}%")
                ->orWhere('title', 'like', "%{$search}%")
                ->orWhereHas('pi', fn ($p) => $p->where('name', 'like', "%{$search}%")));
        }

        return $query;
    }

    /**
     * One application as GMU sees it: the header and the eight steps on top, and
     * below them what the step needs. The current step opens by default; a step
     * already done opens its record (?step=0…7), and ?step=history the history.
     */
    public function show(Request $request, SeedApplication $application)
    {
        if ($this->workflow->releaseOverdue(['seed_application_id' => $application->id])) {
            $application->refresh();
        }
        $application->load(['call', 'pi', 'budgetItems', 'documents', 'screener', 'screenings.screener', 'approvals.decider',
            'assignments.reviewer', 'rounds.reviews.assignment.reviewer', 'rounds.decider']);

        $current = $application->trackIndex();
        $asked = $request->query('step');
        $shown = $asked === 'history' ? 'history'
            : (is_numeric($asked) && (int) $asked >= 0 && (int) $asked <= $current ? (int) $asked : $current);
        // Screening has a record only once it happened; before that its step shows the note.
        if ($shown === 1 && $application->status !== SeedGrant::SUBMITTED && $application->screenings->isEmpty()) {
            $shown = 0;
        }

        $stage = $application->stage();
        $taken = $application->stageAssignments($stage)->whereNull('removed_at')->pluck('reviewer_id')
            ->merge($this->workflow->excludedReviewerIds($application));

        $data = [
            'application' => $application,
            'stage'       => $stage,
            'current'     => $current,
            'shown'       => $shown,
            'candidates'  => User::where('is_active', true)->whereNotIn('id', $taken)->orderBy('name')->get(['id', 'name', 'research_center']),
            'roundDone'   => ($r = $application->openRound()) ? $this->workflow->roundComplete($r) : false,
            'waiting'     => collect(),
            'position'    => null,
            'previous'    => null,
            'next'        => null,
        ];

        if ($shown === 1) {
            $data += [
                'facts'      => $this->workflow->screeningFacts($application),
                'sections'   => SeedScreening::sectionOptions($application->call->form()),
            ];
        }
        if ($shown === 2) {
            $slots = $this->workflow->conceptSlots($application);
            $round = $application->openRound('concept');
            // Where this note stands among the call's, so GMU decides with the ranking in view.
            $ranked = $application->call->form()->scored('concept') ? RankingController::rankConcept($application->call)->whereNotNull('means')->values() : collect();
            $at = $ranked->search(fn ($row) => $row['application']->id === $application->id);
            $application->loadMissing('developmentMarker');
            $data += [
                'score'     => $application->conceptScore(),
                'standing'  => $at === false ? null : ['rank' => $at + 1, 'of' => $ranked->count(), 'means' => $ranked[$at]['means']],
                'slots'     => $slots,
                'reviewsIn' => $round ? $this->workflow->conceptReviewsIn($application, $round) : null,
                'pool'      => $this->reviewerPool($application, $slots),
                // Checked afresh, so someone named only in a revision still shows.
                'flags'     => collect($slots)->filter(fn ($a) => $a?->reviewer)->map(fn ($a) => $this->workflow->nameFlag($a->reviewer, $application)),
            ];
        }
        if ($shown === 4) {
            // The same name flag as at concept review, by person: those GMU can add and those on the panel.
            $data['flags'] = $data['candidates']->concat($application->stageAssignments('proposal')->pluck('reviewer')->filter())
                ->mapWithKeys(fn (User $u) => [$u->id => $this->workflow->nameFlag($u, $application)])->filter();
        }
        if ($application->status === SeedGrant::SUBMITTED) {
            $waiting = $this->waitingToScreen($application->call);
            $at = $waiting->search(fn ($a) => $a->id === $application->id);
            $data = array_merge($data, [
                'waiting'  => $waiting,
                'position' => $at === false ? null : $at + 1,
                'previous' => $at ? $waiting[$at - 1] : null,
                'next'     => $at === false ? null : $waiting->get($at + 1),
            ]);
        }

        return view('seed.submissions-show', $data);
    }

    /**
     * Who GMU can pick for a concept note: people with the Reviewer role, less
     * the applicant, anyone else ruled out for this call and those already on
     * the panel, each with what helps choose (centre, section, open reviews)
     * and the name flag against this note's mentor and co-investigators.
     */
    private function reviewerPool(SeedApplication $application, array $slots)
    {
        $out = $this->workflow->excludedReviewerIds($application)
            ->push($application->pi_id)
            ->merge(collect($slots)->filter()->pluck('reviewer_id'));

        $people = User::where('is_active', true)->where('is_reviewer', true)->whereNotIn('id', $out)->orderBy('name')
            ->get(['id', 'name', 'designation', 'research_center', 'department']);

        $open = SeedReviewerAssignment::active()->whereIn('reviewer_id', $people->pluck('id'))
            ->whereHas('application', fn ($q) => $q->whereIn('status', [SeedGrant::CONCEPT_REVIEW, SeedGrant::PROPOSAL_REVIEW]))
            ->with('application.rounds.reviews')->get()
            ->reject(fn ($a) => $a->submittedIn($a->application->openRound($a->stage)) !== null)
            ->countBy('reviewer_id');

        // Anyone whose 48 hours on this very note already ran out: GMU may pick them again, knowing it.
        $ranOut = $application->assignments()->where('stage', 'concept')->whereNotNull('released_at')->pluck('reviewer_id');

        return $people->map(fn (User $u) => [
            'id'      => $u->id,
            'name'    => $u->name,
            'about'   => collect([$u->designation, $u->research_center, $u->department])->filter()->implode(' · '),
            'open'    => $open[$u->id] ?? 0,
            'flag'    => $this->workflow->nameFlag($u, $application),
            'ranOut'  => $ranOut->contains($u->id),
        ])->values();
    }

    /** The old screening address: screening is now a step of the application's page. */
    public function screening(SeedApplication $application)
    {
        return redirect()->route('seed.submissions.show', [$application, 'step' => 1]);
    }

    /** Where GMU lands after each screening: the call's notes still waiting, oldest first. */
    public function screeningQueue(SeedCall $call)
    {
        return view('seed.screening-queue', [
            'call'     => $call,
            'waiting'  => $this->waitingToScreen($call),
            'screened' => session('screened'),
        ]);
    }

    private function waitingToScreen(SeedCall $call)
    {
        return $call->applications()->where('status', SeedGrant::SUBMITTED)->with('pi')
            ->orderBy('concept_submitted_at')->orderBy('id')->get();
    }

    public function screen(Request $request, SeedApplication $application)
    {
        $data = $request->validate([
            'checks'     => ['array'],
            'checks.*'   => ['boolean'],
            'reasons'    => ['array'],
            'reasons.*'  => ['nullable', 'string', 'max:500'],
            'sections'   => ['array'],
            'sections.*' => ['string', 'max:5'],
            'result'     => ['required', Rule::in(['eligible', 'return', 'ineligible'])],
            'note'       => ['nullable', 'string', 'max:2000'],
        ]);

        // GMU no longer answers judgement questions (the owner, 15 Dec 2026): the decision is enough.
        $this->workflow->screen($application, $request->user(), $data['checks'] ?? [], $data['result'], $data['note'] ?? null,
            array_filter($data['reasons'] ?? []), $data['sections'] ?? []);

        return redirect()->route('seed.screening.queue', $application->seed_call_id)->with('screened', [
            'result'    => $data['result'],
            'reference' => $application->reference,
            'name'      => $application->pi->name,
            'sections'  => $this->workflow->sectionPhrase($data['sections'] ?? []),
        ]);
    }

    public function assign(Request $request, SeedApplication $application)
    {
        $data = $request->validate(['reviewer_id' => ['required', 'exists:users,id']]);

        $assignment = $this->workflow->assignReviewer($application, User::findOrFail($data['reviewer_id']), $request->user());

        return back()->with('success', $assignment->reviewer->name . ' added as Reviewer ' . $assignment->label . '. They must declare any conflict before reviewing.');
    }

    public function unassign(Request $request, SeedApplication $application, SeedReviewerAssignment $assignment)
    {
        abort_unless($assignment->seed_application_id === $application->id, 404);

        if ($assignment->stage === 'concept') {
            $this->workflow->withdrawReviewer($assignment, $request->user());

            return back()->with('success', $assignment->reviewer->name . ' is withdrawn and has been told. Pick someone else as Reviewer ' . $assignment->label . '.');
        }

        $this->workflow->removeReviewer($assignment);

        return back()->with('success', 'Reviewer removed.');
    }

    /** Concept notes: GMU sends to Reviewer A and B together (or to the one slot left empty). */
    public function sendToReviewers(Request $request, SeedApplication $application)
    {
        $data = $request->validate(['reviewers' => ['required', 'array'], 'reviewers.*' => ['nullable', 'integer']],
            ['reviewers.required' => 'Pick Reviewer A and Reviewer B.']);

        $this->workflow->sendToReviewers($application, $data['reviewers'], $request->user());

        return redirect()->route('seed.submissions.show', $application)
            ->with('success', 'Sent. Each reviewer has been told and has ' . Workflow::REVIEW_HOURS . ' hours from now.');
    }

    /** GMU's own mark on a concept note: applicant development and mentorship, at any time. */
    public function markDevelopment(Request $request, SeedApplication $application)
    {
        $data = $request->validate([
            'development_mark' => ['required', 'numeric', 'min:0'],
            'development_note' => ['nullable', 'string', 'max:1000'],
        ], ['development_mark.required' => 'Choose a mark for mentorship.']);

        $this->workflow->markDevelopment($application, $request->user(), (float) $data['development_mark'], $data['development_note'] ?? null);

        return back()->with('success', 'Mentorship marked ' . SeedGrant::trimNumber($application->development_mark) . ' out of ' . SeedGrant::trimNumber($application->call->form()->gmuCriterion()[2]) . '.');
    }

    public function startReview(Request $request, SeedApplication $application)
    {
        $data = $request->validate(['due_at' => ['nullable', 'date']]);

        $round = $this->workflow->startReview($application, $data['due_at'] ?? null);

        return back()->with('success', 'Sent to reviewers. Reviews are due ' . $round->due_at->format('j M Y') . '.');
    }

    public function decide(Request $request, SeedApplication $application)
    {
        $data = $request->validate([
            'decision'        => ['required', 'string'],
            'decision_note'   => ['nullable', 'string', 'max:5000'],
            'response_due_at' => ['nullable', 'date', 'after:today'],
        ]);

        $this->workflow->decide($application, $request->user(), $data['decision'], $data['decision_note'] ?? null, $data['response_due_at'] ?? null);

        return back()->with('success', 'Decision recorded: ' . $application->fresh()->statusLabel() . '. The applicant has been told.');
    }

    public function issueAgreement(Request $request, SeedApplication $application)
    {
        $this->workflow->issueAgreement($application);

        return redirect()->route('seed.applications.agreement', $application)->with('success', 'Agreement issued. The PI has been asked to accept it.');
    }

    public function uploadSignedAgreement(Request $request, SeedApplication $application)
    {
        $request->validate(['file' => UploadRules::for(['pdf'], UploadRules::MAX_STANDARD, true)]);
        $file = $request->file('file');

        $path = GrantFiles::replace($file, 'seed-grant/' . $application->reference, $application->signed_agreement_path);
        $this->workflow->recordSignedAgreement($application, $path, $file->getClientOriginalName());

        return back()->with('success', 'Signed agreement uploaded. The grant is awarded.');
    }
}
