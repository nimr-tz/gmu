<?php

namespace App\Support;

use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Services\SeedGrant\Workflow;
use App\Support\SeedGrant as S;
use Illuminate\Support\Collection;

/**
 * GMU's home page (dashboard/index), built around the work: what waits on GMU sorted into
 * piles of the same task, where each call's applications stand, and who is still reviewing.
 */
final class GmuDesk
{
    /** The stages the work falls in, as the page's bar shows them. Everything but donor is the seed grant. */
    public const STAGES = ['concept' => 'Concept notes', 'proposal' => 'Full proposals', 'approval' => 'Sign-off and agreements', 'donor' => 'Donor funding'];

    /**
     * The piles, in the order the work happens: key => [stage, title, what it asks
     * of GMU, icon, workspace]. The workspace is how the pile opens, shaped for its job: dashboard/work/{name}.
     * App\Support\GmuWaiting says which pile a row is in.
     */
    public const PILES = [
        'screen'     => ['concept', 'Screen concept notes', 'Check each note against the call’s rules', 'search', 'read'],
        'reviewers'  => ['concept', 'Pick reviewers', 'Choose Reviewer A and Reviewer B for each note', 'user-plus', 'match'],
        'replace'    => ['concept', 'Replace a reviewer', 'A reviewer has left the note. Pick someone to take their place', 'rotate-ccw', 'match'],
        'mentorship' => ['concept', 'Mark mentorship', 'GMU’s own marks. No need to wait for the reviewers', 'graduation-cap', 'mark'],
        'decide'     => ['concept', 'Pick the shortlist', 'Both reviews are in. Pick the ones to shortlist; the rest need nothing', 'scale', 'compare'],
        'release'    => ['concept', 'Release the results', 'Every review is in. Nobody has been told yet', 'mail', 'release'],
        'proposals'  => ['proposal', 'Send proposals to review', 'Choose the reviewers and send', 'send', 'panel'],
        'reassign'   => ['proposal', 'Replace a proposal reviewer', 'A reviewer stepped back', 'rotate-ccw', 'panel'],
        'overdue'    => ['proposal', 'Late proposal reviews', 'The due date has passed', 'clock', 'compare'],
        'round'      => ['proposal', 'Decide on full proposals', 'Every review in the round is in', 'scale', 'compare'],
        'ranking'    => ['approval', 'Sign off recommended', 'Ticked best first, as far as each call’s money goes', 'list-ordered', 'ladder'],
        'agreement'  => ['approval', 'Issue agreements', 'Approved, and waiting for the grant agreement', 'file-text', 'papers'],
        'signed'     => ['approval', 'Upload signed copies', 'Accepted online, and the signed copy is still to file', 'upload', 'papers'],
        'found'      => ['donor', 'Check found calls', 'From the daily search. Read, check, then post', 'globe', 'found'],
        'told'       => ['donor', 'Calls colleagues saw', 'Read each one, then post it or say why not', 'message-square', 'told'],
        'part'       => ['donor', 'Check NIMR’s part', 'A colleague is in a consortium. Only GMU sees this', 'lock', 'applying'],
        'leads'      => ['donor', 'Bring people together', 'More want to lead than the donor accepts', 'users', 'leads'],
        'newlead'    => ['donor', 'Settle a new lead', 'The lead changed, or cannot go on', 'user-plus', 'applying'],
        'panel'      => ['donor', 'Choose two reviewers', 'A scientist and a finance officer for each draft', 'user-plus', 'applying'],
        'comments'   => ['donor', 'Pass on the comments', 'The lead gets both reviewers’ comments together', 'send', 'applying'],
        'version'    => ['donor', 'Check new versions', 'Every comment is answered. Send it up, or back', 'clipboard-check', 'applying'],
        'letter'     => ['donor', 'Add signed letters', 'Approved, and waiting for the letter of support', 'upload', 'applying'],
        'chase'      => ['donor', 'Chase late reports', 'The lead PI has not sent the report', 'bell', 'calendar'],
        'report'     => ['donor', 'Review reports', 'Check the report before it goes to the donor', 'eye', 'calendar'],
        'send'       => ['donor', 'Send reports to donors', 'Checked and ready to go', 'send', 'calendar'],
        'team'       => ['donor', 'Select proposal teams', 'Staff have said they are interested', 'users', 'people'],
        'internal'   => ['donor', 'Finish internal reviews', 'The proposal is in GMU’s internal review', 'clipboard-check', 'steps'],
        'submit'     => ['donor', 'Submit to donors', 'Signed off, and ready to submit', 'upload', 'steps'],
        'closeout'   => ['donor', 'Start closeouts', 'The award has ended', 'award', 'steps'],
    ];

    /**
     * The rows from GmuWaiting, gathered into their piles; in each, late first, then the longest waiting.
     *
     * @return Collection<string, array{part: string, stage: string, icon: string, title: string, what: string, rows: Collection, late: int}>
     */
    public static function piles(Collection $waiting): Collection
    {
        $rows = GmuWaiting::order($waiting)->groupBy('pile');

        return collect(self::PILES)->filter(fn ($pile, $key) => $rows->has($key))->map(fn ($pile, $key) => [
            'part' => $pile[0] === 'donor' ? 'donor' : 'seed', 'stage' => $pile[0], 'title' => $pile[1], 'what' => $pile[2], 'icon' => $pile[3], 'view' => $pile[4],
            'rows' => $rows[$key], 'late' => $rows[$key]->where('late', true)->count(),
        ]);
    }

    /** The pile the page opens on: the seed grant's late work and empty reviewer places, then its longest waiting, else donor funding's. */
    public static function first(Collection $piles): ?string
    {
        return $piles->map(fn ($pile, $key) => [
            $pile['part'] === 'seed' ? 0 : 1,
            $pile['part'] === 'seed' && ($pile['late'] || $key === 'replace') ? 0 : 1,
            $pile['rows']->map(fn ($row) => ($row['since'] ?? $row['date'])?->timestamp ?? PHP_INT_MAX)->min(),
        ])->sort()->keys()->first();
    }

    /** Every application with what these pages read, once. */
    public static function applications(): Collection
    {
        return SeedApplication::with(['pi:id,name', 'call', 'rounds.reviews', 'assignments.reviewer:id,name'])->get();
    }

    /**
     * Each running call: how many applications are at each step, and how many of those wait on GMU.
     * Drafts and closed calls show only while they have something in progress.
     */
    public static function standing(Collection $applications, Workflow $workflow): Collection
    {
        $finished = [...S::CLOSED_STATUSES, S::AWARDED];

        return SeedCall::where('status', '!=', 'draft')->latest('id')->get()
            ->map(function (SeedCall $call) use ($applications, $finished, $workflow) {
                $mine = $applications->where('seed_call_id', $call->id);
                $live = $mine->whereNotIn('status', S::CLOSED_STATUSES);

                return [
                    'call'     => $call,
                    'steps'    => array_map(function ($step) use ($live, $workflow) {
                        $here = $live->whereIn('status', $step[2]);

                        return ['label' => $step[0], 'count' => $here->count(),
                            'gmu' => $here->filter(fn ($a) => $a->status !== S::DRAFT && GmuNext::step($a, $workflow))->count()];
                    }, S::TRACK),
                    'closed'   => $mine->count() - $live->count(),
                    'approved' => (int) $mine->whereIn('status', S::APPROVED_STATUSES)->sum('approved_amount'),
                    'running'  => $call->status === 'open' || $mine->whereNotIn('status', [...$finished, S::DRAFT])->isNotEmpty(),
                ];
            })
            ->where('running', true)
            ->sortBy(fn ($row) => $row['call']->status === 'open' ? 0 : 1)->values();
    }

    /**
     * Who still has reviews to send, the first to run out of time on top:
     * [name, left, done, ends (soonest), concept (counts its 48 hours), late, unopened, url].
     */
    public static function reviewers(Collection $applications): Collection
    {
        $people = [];
        foreach ($applications as $a) {
            if (! $round = $a->openRound()) {
                continue;
            }
            foreach ($a->activeAssignments($round->stage) as $slot) {
                $who = &$people[$slot->reviewer_id];
                $who ??= ['name' => $slot->reviewer?->name ?? 'Former user', 'left' => 0, 'done' => 0, 'ends' => null, 'concept' => true, 'late' => false, 'unopened' => 0, 'url' => null];
                if ($slot->submittedIn($round)) {
                    $who['done']++;
                    unset($who);

                    continue;
                }
                $concept = $round->stage === 'concept';
                $ends = $concept ? $slot->due_at : $round->due_at?->copy()->endOfDay();
                $who['left']++;
                $who['unopened'] += $concept && ! $slot->opened_at ? 1 : 0;
                if ($who['url'] === null || ($ends && (! $who['ends'] || $ends->lt($who['ends'])))) {
                    $who = ['ends' => $ends, 'concept' => $concept, 'late' => (bool) $ends?->isPast(), 'url' => $a->gmuUrl()] + $who;
                }
                unset($who);
            }
        }

        return collect($people)->where('left', '>', 0)->sortBy(fn ($who) => $who['ends']?->timestamp ?? PHP_INT_MAX)->values();
    }
}
