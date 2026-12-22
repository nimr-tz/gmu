<?php

namespace App\Http\Controllers\SeedGrant;

use App\Http\Controllers\Controller;
use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Services\SeedGrant\Workflow;
use App\Support\ResultLetter;
use App\Support\Shortlist;
use Illuminate\Http\Request;

/**
 * A call's shortlist. GMU releases the concept note results here, to every applicant at once, and
 * sets the day full proposals are due. Afterwards it is the list itself, which the DRCP and the
 * Director General read as a copy: it holds no decision for them.
 */
class ShortlistController extends Controller
{
    /** Stands in for the deadline in a letter shown before GMU has chosen it; the page fills it in. */
    public const DUE = '[date]';

    public function show(Request $request, SeedCall $call, Workflow $workflow)
    {
        $manage = $request->user()->can('manage-seed-grants');
        abort_unless($manage || $request->user()->can('approve-seed-grants'), 403);
        // Leaders have nothing to read until the results are out.
        abort_unless($manage || $call->shortlist_released_at, 404);

        $list = Shortlist::of($call);
        // GMU works on the release while notes are still to be told; else it is the list.
        if ($manage && (! $call->shortlist_released_at || $list->held()->concat($list->open)->isNotEmpty())) {
            return $this->release($request, $call, $list, $workflow);
        }

        return view('seed.shortlist', [
            'call'   => $call,
            'manage' => $manage,
            'in'     => $list->through->load('budgetItems'),
            'out'    => $list->declined->count(),
            'calls'  => SeedCall::whereNotNull('shortlist_released_at')->latest('shortlist_released_at')->get(),
        ]);
    }

    private function release(Request $request, SeedCall $call, Shortlist $list, Workflow $workflow)
    {
        // Their own note is among them: they may not see how it stands.
        if ($list->hasOwnOf($request->user())) {
            return redirect()->route('seed.ranking', ['call' => $call->id, 'stage' => 'concept'])
                ->with('error', 'Your own concept note is in this call, so someone else in GMU releases the results.');
        }

        $ranked = RankingController::rankConcept($call)->whereNotNull('means')->values();
        $place = $ranked->mapWithKeys(fn ($row, $i) => [$row['application']->id => [$i + 1, $row['means']['total']]]);
        $rows = fn ($held, string $choice) => $held->load('budgetItems')->map(fn (SeedApplication $a) => [
            'application' => $a, 'rank' => $place[$a->id][0] ?? null, 'score' => $place[$a->id][1] ?? null,
            'picked' => $a->heldResult() !== null, 'marked' => $a->development_mark !== null || ! $a->canMarkDevelopment(),
            'letter' => ResultLetter::for($a, $choice, $a->shortlist_note, self::DUE, $list->counts()), 'comments' => ResultLetter::hasComments($a),
        ])->sortBy(fn ($row) => $row['rank'] ?? PHP_INT_MAX)->values();

        $in = $rows($list->in, 'advance');

        return view('seed.shortlist-release', [
            'call'    => $call,
            'list'    => $list,
            'in'      => $in,
            'out'     => $rows($list->declining(), 'decline'),
            'lowest'  => $in->max('rank'),   // the last rank picked: anything above it and not picked is worth a second look
            'asked'   => $list->in->sum(fn (SeedApplication $a) => $a->budgetTotal('concept')),
            'leaders' => $workflow->leadership(),
            // The call's own date, while it still leaves time to write.
            'due'     => $call->proposal_deadline?->isAfter(today()) ? $call->proposal_deadline->toDateString() : null,
        ]);
    }

    public function store(Request $request, SeedCall $call, Workflow $workflow)
    {
        abort_unless($request->user()->can('manage-seed-grants'), 403);
        $data = $request->validate(['proposal_deadline' => ['nullable', 'date']]);

        $told = $workflow->releaseShortlist($call, $request->user(), $data['proposal_deadline'] ?? null);

        return redirect()->route('seed.shortlist', $call)->with('success', 'The results are out. ' . ($told['in'] + $told['out']) . ' '
            . str('applicant')->plural($told['in'] + $told['out']) . ' told: ' . $told['in'] . ' shortlisted, ' . $told['out'] . ' not shortlisted.');
    }
}
