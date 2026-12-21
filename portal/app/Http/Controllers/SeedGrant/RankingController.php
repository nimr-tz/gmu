<?php

namespace App\Http\Controllers\SeedGrant;

use App\Http\Controllers\Controller;
use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Services\SeedGrant\Workflow;
use App\Support\SeedGrant;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The rankings of a call, by the reviewers' mean score, ties broken on science, then
 * feasibility, then relevance. Concept notes (GMU only): the order GMU shortlists from,
 * with no pass mark. Full proposals: with the funding threshold drawn across.
 */
class RankingController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->can('manage-seed-grants') || $request->user()->can('approve-seed-grants'), 403);

        $manage = $request->user()->can('manage-seed-grants');
        $call = \App\Support\CallPicker::pick($request, [SeedGrant::RECOMMENDED, SeedGrant::PROPOSAL_REVIEW], $manage);
        abort_unless($call, 404);

        // Shortlisting is GMU's; the DRCP and the DG decide on full proposals only.
        if ($manage && $this->stageShown($request, $call) === 'concept') {
            return $this->concept($call);
        }

        $ranked = self::rank(SeedApplication::with(['pi', 'budgetItems', 'rounds.reviews'])
            ->where('seed_call_id', $call->id)
            ->whereNotIn('status', SeedGrant::CONCEPT_STATUSES)
            ->get());

        $recommended = $ranked->where('application.status', '!=', SeedGrant::NOT_RECOMMENDED)
            ->filter(fn ($row) => $row['passes']);

        // GMU signs off from its ranking; the DRCP and the DG read theirs (the owner's Approvals design).
        return view($manage ? 'seed.ranking' : 'seed.ranking-readonly', [
            'call'        => $call,
            'ranked'      => $ranked,
            'recommendedTotal' => $recommended->sum(fn ($r) => $r['application']->budgetTotal('proposal')),
            'recommendedCount' => $recommended->count(),
            'awaitingCount'    => $ranked->where('application.status', SeedGrant::RECOMMENDED)->count(),
            'calls'            => \App\Support\CallPicker::options($manage),
            'nextAfterGmu'     => $call->form()->nextApprovalLevel('gmu'),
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

    private function concept(SeedCall $call)
    {
        $rows = self::rankConcept($call);
        $status = fn (string ...$in) => $rows->whereIn('application.status', $in);

        return view('seed.ranking-concept', [
            'call'        => $call,
            'rows'        => $rows,
            'rankedCount' => $rows->whereNotNull('means')->count(),
            'toDecide'    => $status(SeedGrant::CONCEPT_REVIEW)->filter(fn ($r) => $r['score']['count'] >= Workflow::MIN_REVIEWERS)->count(),
            // GMU's own marks still to give, on every note not decided yet.
            'toMark'      => $call->form()->gmuCriterion() ? $call->applications()->whereNull('development_mark')
                ->whereIn('status', [SeedGrant::SCREENED, SeedGrant::CONCEPT_REVIEW, SeedGrant::CONCEPT_REVISION])->count() : 0,
            'shortlisted' => $rows->whereNotIn('application.status', SeedGrant::CONCEPT_STATUSES)->count(),
            // Eligible notes with no score to rank yet: another may still come above those ranked.
            'toCome'      => $status(SeedGrant::CONCEPT_REVIEW, SeedGrant::CONCEPT_REVISION)->whereNull('means')->count()
                + $call->applications()->whereIn('status', [SeedGrant::SUBMITTED, SeedGrant::SCREENED])->count(),
            'calls'       => \App\Support\CallPicker::options(),
        ]);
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
        SeedApplication::with('call')->whereIn('id', $data['ids'])->where('status', SeedGrant::RECOMMENDED)->get()
            ->each(function (SeedApplication $application) use ($workflow, $request, &$sent, &$next) {
                $workflow->approve($application, $request->user(), 'gmu', 'approved', null);
                $next = $application->call->form()->nextApprovalLevel('gmu');
                $sent++;
            });

        $to = match ($next) { 'drcp' => 'sent to the DRCP', 'dg' => 'sent to the Director General', default => 'approved' };

        return back()->with('success', $sent . ' ' . str('proposal')->plural($sent) . ' ' . $to . '.');
    }

    /**
     * A concept note is ranked once both reviewers and GMU have marked it, and not while it is being revised:
     * its score then belongs to the text it is replacing. It has no threshold to pass.
     *
     * @return Collection<int, array{application:SeedApplication, means:?array, score:?array, passes:bool}>
     */
    public static function rank(Collection $applications, string $stage = 'proposal'): Collection
    {
        return $applications
            ->map(function (SeedApplication $a) use ($stage) {
                $means = $a->meanScores($stage);
                $score = null;
                if ($stage === 'concept') {
                    $score = $a->conceptScore();
                    $means = $score['total'] === null || $a->status === SeedGrant::CONCEPT_REVISION ? null : ['total' => $score['total']] + $means;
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
