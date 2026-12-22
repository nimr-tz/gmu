<?php

namespace App\Http\Controllers\SeedGrant;

use App\Http\Controllers\Controller;
use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Services\SeedGrant\Workflow;
use App\Support\CallMoney;
use App\Support\DeskWork;
use App\Support\SeedGrant;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The rankings of a call, by the reviewers' mean score, ties broken on science, then
 * feasibility, then relevance. GMU works from one ladder for both stages (seed/ranking): the
 * chosen application's marks and its decision open beside it. Concept notes (GMU only) have no
 * pass mark; full proposals have one, and GMU ticks what goes up as far as the money reaches.
 */
class RankingController extends Controller
{
    /** What an application on the ladder needs, in the order GMU should take them: key => filter label. */
    public const NEEDS = [
        'sign' => 'To sign off', 'decide' => 'To decide', 'assign' => 'Needs reviewers', 'mark' => 'To mark', 'wait' => 'In review', 'up' => 'With the DRCP or DG',
        'through' => ['concept' => 'Shortlisted', 'proposal' => 'Approved'], 'out' => ['concept' => 'Not shortlisted', 'proposal' => 'Not recommended'],
    ];

    public function __construct(private Workflow $workflow) {}

    public function index(Request $request)
    {
        abort_unless($request->user()->can('manage-seed-grants') || $request->user()->can('approve-seed-grants'), 403);

        $manage = $request->user()->can('manage-seed-grants');
        $call = \App\Support\CallPicker::pick($request, [SeedGrant::RECOMMENDED, SeedGrant::PROPOSAL_REVIEW], $manage);
        abort_unless($call, 404);

        // Shortlisting and sign-off are GMU's; the DRCP and the DG read the full proposals' ranking (the owner's Approvals design).
        if ($manage) {
            return $this->ladder($request, $call, $this->stageShown($request, $call));
        }

        $ranked = self::rankProposals($call);
        $recommended = $ranked->where('application.status', '!=', SeedGrant::NOT_RECOMMENDED)
            ->filter(fn ($row) => $row['passes']);

        return view('seed.ranking-readonly', [
            'call'        => $call,
            'ranked'      => $ranked,
            'recommendedTotal' => $recommended->sum(fn ($r) => $r['application']->budgetTotal('proposal')),
            'recommendedCount' => $recommended->count(),
            'awaitingCount'    => $ranked->where('application.status', SeedGrant::RECOMMENDED)->count(),
            'calls'            => \App\Support\CallPicker::options($manage),
        ]);
    }

    /** ?stage picks the ranking; otherwise the one with work in it: concept notes until proposals are being reviewed. */
    private function stageShown(Request $request, SeedCall $call): string
    {
        if (in_array($request->query('stage'), ['concept', 'proposal'], true)) {
            return $request->query('stage');
        }
        $has = fn (array $statuses) => $call->applications()->whereIn('status', $statuses)->exists();

        return $has([SeedGrant::SCREENED, SeedGrant::CONCEPT_REVIEW, SeedGrant::CONCEPT_REVISION])
            && ! $has([SeedGrant::PROPOSAL_REVIEW, SeedGrant::PROPOSAL_REVISION, SeedGrant::RECOMMENDED]) ? 'concept' : 'proposal';
    }

    /**
     * GMU's ladder. The one opened beside it is ?open, else the first that waits on GMU, else the best ranked.
     * ?show narrows it to one need, so GMU can take the marks or the decisions one after another.
     */
    private function ladder(Request $request, SeedCall $call, string $stage)
    {
        $rows = $this->rows($call, $stage);
        $counts = $rows->countBy('needs');
        $show = $counts->has((string) $request->query('show')) ? $request->query('show') : 'all';
        $open = $rows->firstWhere('application.id', (int) $request->query('open'))
            ?? ($show !== 'all' ? $rows->firstWhere('needs', $show) : null)
            ?? $rows->sortBy(fn ($row) => array_search($row['needs'], array_keys(self::NEEDS), true))->first(fn ($row) => in_array($row['needs'], ['sign', 'decide', 'assign', 'mark'], true))
            ?? $rows->first();

        // Ticked to begin with: the best recommended ones, as far as the money left goes.
        $money = $stage === 'proposal' ? CallMoney::of($call, $call->applications()->with('budgetItems')->get()) : null;
        $sign = $rows->where('needs', 'sign')->map(fn ($row) => ['id' => $row['application']->id, 'amount' => $row['amount']])->values();

        return view('seed.ranking', [
            'call'  => $call,
            'stage' => $stage,
            'rows'  => $rows,
            'counts' => $counts,
            'show'   => $show,
            'open'  => $open,
            'panel' => $open ? $this->panelData($open, $rows, $stage) : null,
            'money' => $money,
            'sign'  => $sign,
            'on'    => $money ? CallMoney::ticks($rows->where('needs', 'sign')->pluck('application'), $money['left']) : collect(),
            'reach' => $stage === 'concept' ? $this->reach($call, $rows) : null,
            // Still writing their full proposal, so not on this ladder yet; or notes not yet with reviewers.
            'toCome' => $call->applications()->whereIn('status', $stage === 'concept' ? [SeedGrant::SUBMITTED, SeedGrant::SCREENED] : [SeedGrant::SHORTLISTED])->count(),
            'toMark' => $stage === 'concept' ? $rows->filter(fn ($row) => $row['unmarked'])->count() : 0,
            'own' => $call->applications()->where('pi_id', $request->user()->id)->where('status', '!=', SeedGrant::DRAFT)->exists(),
            'calls' => \App\Support\CallPicker::options(),
            'nextAfterGmu' => $call->form()->nextApprovalLevel('gmu'),
        ]);
    }

    /** One application's marks and decision, fetched when GMU picks it on the ladder. */
    public function panel(Request $request, SeedApplication $application)
    {
        abort_unless($request->user()->can('manage-seed-grants'), 403);
        $stage = $request->query('stage') === 'concept' ? 'concept' : 'proposal';
        $rows = $this->rows($application->call, $stage);
        abort_unless($row = $rows->firstWhere('application.id', $application->id), 404);

        return view('seed.ranking.panel', $this->panelData($row, $rows, $stage));
    }

    private function panelData(array $row, Collection $rows, string $stage): array
    {
        $a = $row['application'];
        $a->loadMissing(['assignments.reviewer', 'rounds.reviews', 'approvals.decider']);

        return ['row' => $row, 'application' => $a, 'stage' => $stage, 'call' => $a->call, 'form' => $a->call->form(),
            'd' => DeskWork::marks($a, $stage), 'of' => $rows->whereNotNull('means')->count()];
    }

    /**
     * The ladder's rows: ranked, then those not ranked yet, each with what it needs next. Full proposals
     * still being written are left out; there is nothing to weigh yet.
     *
     * @return Collection<int, array{application:SeedApplication, means:?array, score:?array, passes:bool, rank:?int, needs:string, amount:int, unmarked:bool}>
     */
    private function rows(SeedCall $call, string $stage): Collection
    {
        $rows = $stage === 'concept' ? self::rankConcept($call)
            : self::rankProposals($call)->reject(fn ($row) => $row['application']->status === SeedGrant::SHORTLISTED)->values();

        return $rows->map(fn ($row, $i) => $row + [
            'rank'     => $row['means'] ? $i + 1 : null,
            'needs'    => $this->needs($row['application'], $stage),
            'amount'   => $row['application']->budgetTotal($stage),
            'unmarked' => $stage === 'concept' && $row['application']->development_mark === null && $row['application']->canMarkDevelopment(),
        ]);
    }

    /** What an application needs at this stage: a key of NEEDS. */
    private function needs(SeedApplication $a, string $stage): string
    {
        $round = $a->openRound($stage);
        if ($stage === 'concept') {
            // Reviewer A and B, from what is loaded: a query for each row would slow a long ranking.
            $panel = $a->activeAssignments('concept')->whereIn('label', Workflow::SLOTS);

            return match (true) {
                $a->status === SeedGrant::CONCEPT_DECLINED => 'out',
                ! in_array($a->status, SeedGrant::CONCEPT_STATUSES, true) => 'through',
                $round && $panel->count() < count(Workflow::SLOTS) => 'assign',
                $round && $panel->every(fn ($slot) => $slot->submittedIn($round) !== null) => 'decide',
                $a->development_mark === null && $a->canMarkDevelopment() => 'mark',
                default => 'wait',
            };
        }

        return match ($a->status) {
            SeedGrant::RECOMMENDED => 'sign',
            SeedGrant::WITH_DRCP, SeedGrant::WITH_DG => 'up',
            SeedGrant::NOT_RECOMMENDED => 'out',
            SeedGrant::PROPOSAL_SUBMITTED => 'assign',
            SeedGrant::PROPOSAL_REVISION => 'wait',
            SeedGrant::PROPOSAL_REVIEW => $round && $this->workflow->roundComplete($round) ? 'decide' : 'wait',
            default => 'through',
        };
    }

    /** The rank the call's money would reach if every note above it were funded at what it asks; null when it reaches them all. */
    private function reach(SeedCall $call, Collection $rows): ?int
    {
        $ranked = $rows->whereNotNull('rank')->where('needs', '!=', 'out')->values();
        $fits = CallMoney::covers($ranked->pluck('amount'), $call->envelope ? (int) $call->envelope : null);

        return $fits > 0 && $fits < $ranked->count() ? $ranked[$fits - 1]['rank'] : null;
    }

    /** Every full proposal of the call, ranked; those not ranked yet come last. */
    private static function rankProposals(SeedCall $call): Collection
    {
        return self::rank($call->applications()->whereNotIn('status', SeedGrant::CONCEPT_STATUSES)
            ->with(['pi', 'call', 'budgetItems', 'rounds.reviews', 'approvals'])->orderBy('reference')->get());
    }

    /** Every concept note of the call that went to reviewers, ranked; those still missing a mark come last. */
    public static function rankConcept(SeedCall $call): Collection
    {
        return self::rank($call->applications()->whereHas('rounds', fn ($q) => $q->where('stage', 'concept'))
            ->with(['pi', 'call', 'budgetItems', 'rounds.reviews.assignment', 'assignments'])->orderBy('reference')->get(), 'concept');
    }

    /** GMU signs off every recommended proposal ticked, sending them to the DRCP. */
    public function send(Request $request, Workflow $workflow)
    {
        abort_unless($request->user()->can('manage-seed-grants'), 403);

        $data = $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer']], ['ids.required' => 'Tick at least one recommended proposal.']);

        $sent = 0;
        $next = null;
        SeedApplication::with('call')->whereIn('id', $data['ids'])->where('status', SeedGrant::RECOMMENDED)
            ->where('pi_id', '!=', $request->user()->id)->get()   // nobody signs off their own
            ->each(function (SeedApplication $application) use ($workflow, $request, &$sent, &$next) {
                $workflow->approve($application, $request->user(), 'gmu', 'approved', null);
                $next = $application->call->form()->nextApprovalLevel('gmu');
                $sent++;
            });

        $to = match ($next) { 'drcp' => 'sent to the DRCP', 'dg' => 'sent to the Director General', default => 'approved' };

        return back()->with('success', $sent . ' ' . str('proposal')->plural($sent) . ' ' . $to . '.');
    }

    /**
     * Nothing is ranked on part of its marks: it needs every reviewer's, and on a concept note GMU's too.
     * Nor is it ranked while being revised: its score then belongs to the text it is replacing.
     * A concept note has no threshold to pass.
     *
     * @return Collection<int, array{application:SeedApplication, means:?array, score:?array, passes:bool}>
     */
    public static function rank(Collection $applications, string $stage = 'proposal'): Collection
    {
        return $applications
            ->reject(fn (SeedApplication $a) => $a->pi_id === auth()->id())   // applicants never see their scores, whatever other role they hold
            ->map(function (SeedApplication $a) use ($stage) {
                $means = $a->meanScores($stage);
                $score = null;
                if ($stage === 'concept') {
                    $score = $a->conceptScore();
                    $means = $score['total'] === null || $a->status === SeedGrant::CONCEPT_REVISION ? null : ['total' => $score['total']] + $means;
                } elseif ($a->status === SeedGrant::PROPOSAL_REVISION
                    || ($a->status === SeedGrant::PROPOSAL_REVIEW && ($means['count'] ?? 0) < Workflow::MIN_REVIEWERS)) {
                    $means = null;
                }

                return ['application' => $a, 'means' => $means, 'score' => $score,
                    'passes' => $stage === 'proposal' && $means !== null && $a->call->form()->meetsThreshold($means)];
            })
            ->sort(function ($x, $y) use ($stage) {
                if (($x['means'] === null) !== ($y['means'] === null)) {
                    return $x['means'] === null ? 1 : -1;
                }
                foreach (array_merge(['total'], $x['application']->call->form()->tieBreak($stage)) as $key) {
                    $cmp = ($y['means'][$key] ?? 0) <=> ($x['means'][$key] ?? 0);
                    if ($cmp !== 0) {
                        return $cmp;
                    }
                }

                return 0;
            })
            ->values();
    }
}
