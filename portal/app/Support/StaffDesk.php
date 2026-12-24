<?php

namespace App\Support;

use App\Models\Award;
use App\Models\FundingCall;
use App\Models\Proposal;
use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Support\SeedGrant as S;
use Illuminate\Support\Collection;

/**
 * The Staff dashboard (dashboard/staff): what is happening in the portal for every staff
 * member, whether or not they have applied (the owner, 22 Dec 2026). Their own applications
 * are on My grants. Nothing here names an applicant, a title, a mark or a reviewer while a
 * call is running: a running call shows totals only, and a project is named once it is awarded.
 */
final class StaffDesk
{
    /** The timeline never looks further ahead than this, so near dates keep their distance. */
    private const DAYS_AHEAD = 120;

    public static function donor(): bool
    {
        return (bool) config('gmu.external_grants');
    }

    /** Every call a staff member can still apply to, the first to close first; one with no date last. */
    public static function openCalls(): Collection
    {
        $m = fn ($n) => rtrim(rtrim(number_format($n / 1e6, 1), '0'), '.') . 'M';

        $seed = SeedCall::where('status', 'open')->get()->filter->acceptingConceptNotes()->map(fn (SeedCall $c) => [
            'id' => $c->id, 'part' => 'seed', 'title' => $c->title, 'by' => 'NIMR internal grant', 'code' => $c->code,
            'money' => 'TZS ' . $m($c->min_amount) . ' to ' . $m($c->max_amount) . ' each', 'about' => $c->summary,
            'closes' => $c->conceptClosesAt(), 'what' => 'Concept notes close', 'hue' => $c->tintClass(), 'url' => route('seed.calls.show', $c),
        ]);
        $donor = self::donor() ? FundingCall::with('donor:id,name,acronym')->where('status', 'open')->get()
            ->reject(fn (FundingCall $c) => $c->deadline && Days::isPast($c->deadline))->map(fn (FundingCall $c) => [
                'id' => $c->id, 'part' => 'donor', 'title' => $c->title, 'by' => $c->donor?->name ?? 'Donor funding', 'code' => $c->reference(),
                'money' => $c->estimated_budget ? DonorLook::shortMoney($c->estimated_budget, $c->currency) : null, 'about' => $c->description,
                'closes' => $c->deadline?->copy()->endOfDay(), 'what' => 'Call closes', 'hue' => 'tint-4', 'url' => route('calls.show', $c),
            ]) : collect();

        return $seed->concat($donor)->sortBy(fn ($c) => $c['closes']?->timestamp ?? PHP_INT_MAX)->values();
    }

    /** One of their seed grant applications, for x-work-card: how far, and who acts next. */
    public static function seedRow(SeedApplication $a): array
    {
        $task = ApplicantView::task($a);
        $missed = $a->submissionClosed();
        $words = ['revise' => ['Respond to the reviewers', 'Write your response'], 'draft' => ['Submit the concept note', 'Continue the concept note'],
            'proposal' => ['Submit the full proposal', 'Write the full proposal'], 'agreement' => ['Accept your agreement', 'Read and accept']];
        if ($task && $a->isReturned()) {
            $words['draft'] = ['Correct what GMU asked and submit it again', 'Correct the concept note'];
        }
        $by = $task && $task[1] && ! Days::isPast($task[1]) ? 'by ' . DonorLook::date($task[1]) : '';

        return ['part' => 'seed', 'application' => $a, 'title' => $a->title, 'reference' => $a->reference, 'under' => $a->call?->title, 'detail' => null,
            'hue' => $a->call?->tintClass() ?? 'tint-1', 'url' => route('seed.applications.show', $a),
            'steps' => array_column(S::TRACK, 0), 'step' => $a->trackIndex(), 'done' => $a->status === S::AWARDED,
            'over' => $missed || in_array($a->status, S::CLOSED_STATUSES, true), 'needs' => $task !== null,
            'next' => $task ? [$words[$task[4]][0], $by] : ($missed ? ['Deadline passed', 'It was not submitted in time, so it did not go to GMU.'] : ApplicantView::waiting($a)),
            'button' => $task ? $words[$task[4]][1] : null,
            'nextUrl' => $task ? route($task[4] === 'agreement' ? 'seed.applications.agreement' : 'seed.applications.edit', $a) : null];
    }

    /** One of their donor proposals, for x-work-card. Needs the review and approval counts loaded, as the lists do. */
    public static function donorRow(Proposal $p): array
    {
        [$status, $tone] = DonorLook::proposalStage($p);
        $revise = $status === 'Revision requested';
        $done = DonorLook::reviewsDone($p);

        return ['part' => 'donor', 'application' => null, 'title' => $p->title, 'reference' => $p->reference(), 'under' => $p->fundingCall?->donor?->name ?? 'Donor funding',
            'detail' => collect([$p->fundingCall?->title, $p->requested_budget !== null ? DonorLook::money($p->requested_budget, $p->currency) . ' requested' : null, $p->leadPi ? 'led by ' . $p->leadPi->name : null])->filter()->implode(' · '),
            'hue' => 'tint-4', 'url' => route('proposals.show', $p), 'status' => $status, 'tone' => $tone,
            'steps' => DonorLook::PROPOSAL_STEPS, 'step' => DonorLook::proposalStep($p), 'done' => $p->status === 'awarded',
            'over' => in_array($p->status, ['declined', 'withdrawn'], true), 'needs' => $revise, 'button' => $revise ? 'Read the comments' : null, 'nextUrl' => $revise ? route('proposals.show', $p) : null,
            'next' => $revise ? ['Answer the review comments', ''] : match ($p->status) {
                'concept', 'under_development' => ['With your team', 'Internal review starts once the proposal is ready.'],
                'internal_review' => ['With the internal reviewers', $done . ' of 3 reviews support it so far.'],
                'approved'  => match (DonorLook::awaiting($p)) {
                    'drcp'  => ['With the DRCP', 'The Director General decides after that.'],
                    'dg'    => ['With the DG', 'The Director General signs the letter of support.'],
                    default => ['Cleared', 'It can now go to the donor.'],
                },
                'submitted' => ['With the donor', $p->submitted_at ? 'Sent on ' . DonorLook::date($p->submitted_at) . '.' : ''],
                'awarded'   => ['Awarded', 'The donor funded it.'],
                'declined'  => ['Not funded', 'The donor did not fund it this time.'],
                default     => ['Withdrawn', 'Nothing more is due.'],
            }];
    }

    /**
     * The closing dates laid out on a line from today: each call's place in per cent and the row it
     * sits on (a date too close to the one before goes a row up), and where each month starts.
     *
     * @return array{marks: Collection, months: list<array{0: string, 1: float}>, rows: int}|null
     */
    public static function timeline(Collection $calls): ?array
    {
        $dated = $calls->filter(fn ($c) => $c['closes'] && Days::until($c['closes']) <= self::DAYS_AHEAD);
        if ($dated->count() < 2) {
            return null;
        }
        $span = max(30, Days::until($dated->last()['closes'])) + 3;
        $ends = [];
        $marks = $dated->map(function ($c) use ($span, &$ends) {
            $at = Days::until($c['closes']) / $span * 100;
            $row = 0;
            while (isset($ends[$row]) && $at - $ends[$row] < 4) {
                $row++;
            }
            $ends[$row] = $at;

            return $c + ['at' => round($at, 2), 'row' => $row];
        })->values();

        $months = [];
        for ($month = now()->startOfMonth()->addMonth(); ($day = Days::until($month)) < $span; $month = $month->copy()->addMonth()) {
            $months[] = [$month->format('F'), round($day / $span * 100, 2)];
        }

        return ['marks' => $marks, 'months' => $months, 'rows' => max(1, count($ends))];
    }

    /**
     * How far each running seed grant call has come, in totals: notes received, still being
     * decided, shortlisted and not taken forward. A call with nothing received yet is left out.
     */
    public static function standing(): Collection
    {
        $counts = SeedApplication::where('status', '!=', S::DRAFT)->selectRaw('seed_call_id, status, count(*) as n')
            ->groupBy('seed_call_id', 'status')->get()->groupBy('seed_call_id');

        return SeedCall::where('status', 'open')->orderBy('id')->get()->map(function (SeedCall $call) use ($counts) {
            $rows = $counts->get($call->id, collect());
            $sum = fn (array $statuses) => (int) $rows->whereIn('status', $statuses)->sum('n');
            $later = [...S::STAGE_GROUPS['proposal'][1], ...S::STAGE_GROUPS['approval'][1], ...S::STAGE_GROUPS['award'][1], S::NOT_RECOMMENDED];

            return ['call' => $call, 'received' => (int) $rows->sum('n'), 'deciding' => $sum(S::STAGE_GROUPS['concept'][1]),
                'shortlisted' => $sum($later), 'out' => $sum([S::INELIGIBLE, S::CONCEPT_DECLINED])];
        })->filter(fn ($row) => $row['received'] > 0)->values();
    }

    /** Projects awarded, the latest first: seed grants with a signed agreement, and donor awards. */
    public static function funded(int $take = 4): Collection
    {
        $seed = SeedApplication::with(['pi:id,name,research_center', 'call'])->where('status', S::AWARDED)->latest('signed_agreement_uploaded_at')->take($take)->get()
            ->map(fn (SeedApplication $a) => ['title' => $a->title, 'lead' => $a->pi?->name, 'centre' => $a->pi?->research_center,
                'by' => $a->call->title, 'part' => 'seed', 'hue' => $a->call->tintClass(), 'date' => $a->signed_agreement_uploaded_at ?? $a->updated_at]);
        $donor = self::donor() ? Award::with(['donor:id,name,acronym', 'proposal.leadPi:id,name,research_center'])->where('status', 'active')->latest('start_date')->take($take)->get()
            ->map(fn (Award $a) => ['title' => $a->title, 'lead' => $a->proposal?->leadPi?->name, 'centre' => $a->proposal?->leadPi?->research_center,
                'by' => $a->donor?->name, 'part' => 'donor', 'hue' => 'tint-4', 'date' => $a->start_date]) : collect();

        return $seed->concat($donor)->sortByDesc(fn ($r) => $r['date']?->timestamp ?? 0)->take($take)->values();
    }

    /** What has happened lately, the latest first: [icon, words, detail, date, url]. Calls added on one day share a row. */
    public static function news(int $take = 4): Collection
    {
        $since = now()->subDays(60);
        $opened = SeedCall::where('status', 'open')->where('opened_at', '>=', $since)->get()
            ->map(fn (SeedCall $c) => ['megaphone', $c->title . ' opened', $c->concept_deadline ? 'Concept notes close ' . $c->concept_deadline->format('j M Y') : 'Internal grant', $c->opened_at, route('seed.calls.show', $c)]);
        $posted = self::donor() ? FundingCall::with('donor:id,name,acronym')->where('status', 'open')->where('created_at', '>=', $since)->get()
            ->groupBy(fn (FundingCall $c) => $c->created_at->toDateString())->map(fn (Collection $day) => $day->count() === 1
                ? ['globe', $day->first()->title, 'New donor call from ' . ($day->first()->donor?->name ?? 'a donor'), $day->first()->created_at, route('calls.show', $day->first())]
                : ['globe', $day->count() . ' donor calls added', $day->map(fn ($c) => $c->donor?->name)->filter()->unique()->take(3)->implode(', '), $day->max('created_at'), route('calls.index')])->values() : collect();
        $awarded = SeedApplication::with('call')->where('status', S::AWARDED)->where('signed_agreement_uploaded_at', '>=', $since)->get()->groupBy('seed_call_id')
            ->map(fn (Collection $of) => ['award', $of->count() . ' ' . str('project')->plural($of->count()) . ' awarded', $of->first()->call->title, $of->max('signed_agreement_uploaded_at'), null])->values();

        return $opened->concat($posted)->concat($awarded)->sortByDesc(fn ($n) => $n[3]->timestamp)->take($take)->values();
    }
}
