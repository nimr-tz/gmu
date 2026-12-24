<?php

namespace App\Support;

use App\Http\Controllers\SeedGrant\RankingController;
use App\Models\Report;
use App\Models\Seed\SeedApplication;
use App\Services\SeedGrant\Workflow;
use App\Support\SeedGrant as S;
use Illuminate\Database\Eloquent\Collection as Models;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What each kind of job on GMU's desk needs to be done there and then. A pile is never just a
 * list (the owner, 21 Dec 2026): it opens as a workspace shaped for its own job, named in
 * GmuDesk::PILES and drawn by dashboard/work/{name}. This gathers the facts each one shows.
 */
final class DeskWork
{
    /** The most items a workspace holds at once; the rest follow as GMU clears them. */
    public const MOST = 24;

    /** The piles, each row filled in for its workspace. $applications is every seed grant application, loaded once. */
    public static function prepare(Collection $piles, Collection $applications, Workflow $workflow): Collection
    {
        return $piles->map(function (array $pile) use ($applications, $workflow) {
            $pile['total'] = $pile['rows']->count();
            // The money, the reports and the found calls are weighed as a whole; the others are worked through in turn.
            if (! in_array($pile['view'], ['ladder', 'calendar', 'found'], true)) {
                $pile['rows'] = $pile['rows']->take(self::MOST);
            }
            if ($pile['part'] === 'seed' && $pile['view'] !== 'release') {   // released a call at a time, not a note
                (new Models($pile['rows']->pluck('model')->all()))->load(['pi', 'budgetItems', 'screenings']);
            }

            return $pile + ['data' => match ($pile['view']) {
                'read'     => $pile['rows']->map(fn ($row) => self::note($row['model'], $workflow)),
                'match'    => self::match($pile['rows'], $workflow),
                'compare'  => self::compare($pile['rows'], $applications),
                'ladder'   => self::ladder($pile['rows'], $applications),
                'papers'   => (new Models($pile['rows']->pluck('model')->all()))->load('approvals'),
                'calendar' => self::calendar($pile['rows']),
                'people'   => (new Models($pile['rows']->pluck('model')->all()))->load(['donor:id,name,acronym', 'interests.user:id,name,designation,research_center']),
                default    => null,
            }];
        });
    }

    /** A concept note to screen: what the study is about, and the figures against the call's limits. */
    private static function note(SeedApplication $a, Workflow $workflow): array
    {
        $form = $a->call->form();
        $years = $form->serviceYears();
        $first = $a->pi?->first_appointment_date;
        $sent = $a->concept_submitted_at ?? now();

        return [
            'problem' => trim(strip_tags($a->sectionText('concept', array_key_first($form->sections('concept')) ?? 'problem'))),
            'asked'   => $a->budgetTotal('concept'),
            'service' => $first && $years !== null ? ['text' => self::length($first->diff($sent)), 'share' => min(1, $first->floatDiffInYears($sent) / max(1, $years)), 'limit' => $years] : null,
            'pages'   => $a->pageEstimate('concept'),
            // The portal checked the rules when the note was sent; only one that no longer holds is worth saying.
            'unmet'   => collect($workflow->screeningFacts($a))->reject(fn ($fact) => $fact['ok'])->values(),
            'returned' => $workflow->wasReturned($a) || $a->screenings->contains('result', 'return'),
        ];
    }

    private static function length(\DateInterval $time): string
    {
        return collect(['year' => $time->y, 'month' => $time->m])->filter()
            ->map(fn ($n, $unit) => $n . ' ' . Str::plural($unit, $n))->implode(' ') ?: 'Under a month';
    }

    /** Notes that need a reviewer, each with its two places and who can fill them, least busy first. */
    private static function match(Collection $rows, Workflow $workflow): Collection
    {
        $pool = new ReviewerPool($workflow);

        return $rows->map(function ($row) use ($pool, $workflow) {
            $slots = $workflow->conceptSlots($row['model']);

            // Someone who said no to this very note comes last.
            return ['slots' => $slots, 'left' => $row['model']->leftPlaces(), 'round' => $row['model']->openRound('concept'), 'empty' => array_keys(array_filter($slots, fn ($s) => $s === null)),
                'pool' => $pool->for($row['model'], $slots)->sortBy([['declined', 'asc'], ['open', 'asc'], ['name', 'asc']])->values()];
        });
    }

    /** Two reviewers' marks side by side, by criterion, and where the note stands. */
    private static function compare(Collection $rows, Collection $applications): Collection
    {
        return $rows->map(function ($row) use ($applications) {
            /** @var SeedApplication $a */
            $a = $row['model'];
            $stage = $a->openRound()?->stage ?? $a->stage();
            $ranked = RankingController::rank($applications->where('seed_call_id', $a->seed_call_id)
                ->filter(fn ($x) => $x->latestRound($stage) !== null), $stage)->whereNotNull('means')->values();
            $at = $ranked->search(fn ($r) => $r['application']->id === $a->id);

            return self::marks($a, $stage) + ['rank' => $at === false ? null : [$at + 1, $ranked->count()]];
        });
    }

    /** What the reviewers gave one application in its latest round, criterion by criterion. The desk and the ranking show it. */
    public static function marks(SeedApplication $a, string $stage): array
    {
        $form = $a->call->form();
        $round = $a->latestRound($stage);
        $reviews = $a->stageAssignments($stage)->filter(fn ($slot) => $slot->submittedIn($round) || ($round?->isOpen() && $slot->isActive()))
            ->sortBy('label')->values()->map(fn ($slot) => ['label' => $slot->label, 'name' => $slot->reviewer?->name ?? 'Former user',
                'review' => $slot->submittedIn($round), 'due' => $stage === 'concept' ? $slot->due_at : $round->due_at]);
        $in = $reviews->filter(fn ($r) => $r['review']?->total !== null)->values();
        $criteria = collect($form->criteria($stage))->map(fn ($c, $key) => [
            'name' => $c[0], 'max' => (float) $c[2], 'min' => $stage === 'proposal' ? ($form->minimums()[$key] ?? null) : null,
            'marks' => $in->map(fn ($r) => ['label' => $r['label'], 'mark' => $r['review']->score($key)])->filter(fn ($m) => $m['mark'] !== null)->values(),
        ])->map(fn ($c) => $c + ['gap' => $c['marks']->count() > 1 ? $c['marks']->max('mark') - $c['marks']->min('mark') : 0]);

        $score = $stage === 'concept' ? $a->conceptScore() : null;

        return ['stage' => $stage, 'round' => $round, 'reviews' => $reviews, 'criteria' => $criteria, 'score' => $score,
            'total' => $stage === 'concept' ? $score['total'] : ($a->meanScores()['total'] ?? null),
            'of' => $stage === 'concept' ? $form->conceptMax() : $form->maxTotal(),
            'widest' => $criteria->sortByDesc('gap')->first(fn ($c) => $c['gap'] > 0),
            'pass' => $stage === 'proposal' ? $form->passMark() : null, 'meets' => $stage === 'proposal' ? $a->meetsThreshold() : null];
    }

    /** Recommended proposals by call, best first, against the money the call has left. */
    private static function ladder(Collection $rows, Collection $applications): Collection
    {
        return $rows->groupBy(fn ($row) => $row['call']->id)->map(function ($mine) use ($applications) {
            $call = $mine->first()['call'];
            $all = $applications->where('seed_call_id', $call->id);
            $ahead = new Models($all->whereIn('status', [S::WITH_DRCP, S::WITH_DG])->all());
            $ahead->loadMissing('budgetItems');
            $ranked = RankingController::rank($all->whereNotIn('status', S::CONCEPT_STATUSES));

            $items = $mine->map(fn ($row) => ['row' => $row, 'amount' => $row['model']->budgetTotal('proposal'),
                'score' => $row['model']->meanScores()['total'] ?? null,
                'rank'  => $ranked->search(fn ($r) => $r['application']->id === $row['model']->id) + 1])->sortBy('rank')->values();
            $money = CallMoney::of($call, $all);
            $on = CallMoney::ticks((new Models($items->pluck('row.model')->all()))->loadMissing('approvals'), $money['left']);

            return $money + [
                'call'     => $call,
                'pass'     => $call->form()->passMark(),
                'max'      => $call->form()->maxTotal() ?: 100,
                'items'    => $items,
                'on'       => $on,
            ];
        })->values();
    }

    /** Each award's whole reporting calendar, so a late report is seen where it falls. */
    private static function calendar(Collection $rows): Collection
    {
        $mine = $rows->keyBy(fn ($row) => $row['model']->id);
        $reports = Report::with(['award.donor:id,name,acronym', 'award.proposal.leadPi:id,name,email'])
            ->whereIn('award_id', $rows->pluck('model.award_id')->unique())->orderBy('period_start')->orderBy('due_date')->get();

        return $reports->groupBy('award_id')->map(fn ($all) => [
            'award'   => $all->first()->award,
            'types'   => $all->pluck('report_type')->unique()->sortDesc()->values(),
            // One column for each reporting period; a report without one stands by its due date.
            'periods' => $all->groupBy(fn (Report $r) => ($r->period_start ?? $r->due_date)?->toDateString() ?? '')->sortKeys()->values(),
            'count'   => $all->filter(fn (Report $r) => $mine->has($r->id))->count(),
        ])->values();
    }
}
