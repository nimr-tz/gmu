<?php

namespace App\Http\Controllers;

use App\Models\Award;
use App\Models\ComplianceCalendar;
use App\Models\EthicsRenewal;
use App\Models\FundingCall;
use App\Models\Proposal;
use App\Models\Report;
use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Models\User;
use App\Services\AI\ComplianceRiskEngine;
use App\Services\SeedGrant\Workflow;
use App\Support\ApplicantView;
use App\Support\Days;
use App\Support\DonorLook;
use App\Support\GmuWaiting;
use App\Support\SeedGrant as S;
use Illuminate\Support\Collection;

/**
 * The home page. While the donor funding part is switched off, everyone lands on
 * the seed grant dashboard. With it on, the owner's external grant pages design
 * puts both parts on one page, each row marked with its part: GMU and the other
 * office roles get "Dashboard" (what waits on GMU, calls closing, deliverables due,
 * awards at a glance); staff get "My grants" (their applications and proposals,
 * deliverables, awards and open calls). The two processes stay separate: this
 * page only reads them side by side. GMU's seed grant overview stays at its own
 * address (seed.overview).
 */
class DashboardController extends Controller
{
    public function index(ComplianceRiskEngine $riskEngine, Workflow $workflow)
    {
        $user = auth()->user();

        // The System administrator has no grant pages: People and roles is their home.
        if ($user->isSystemAdmin()) {
            return redirect()->route('admin.users.index');
        }

        // Finance and Legal have no dashboard and do not apply: their work starts at the
        // award (the owner's side panel for Finance; Legal only once a grant is won). With
        // donor funding off, what is left for them is the reviews GMU assigns and their notifications.
        if ($user->startsAtAward()) {
            return redirect()->route(match (true) {
                (bool) config('gmu.external_grants') => 'awards.index',
                \App\Models\Seed\SeedReviewerAssignment::where('reviewer_id', $user->id)->whereNull('removed_at')->exists() => 'seed.reviews.index',
                default => 'notifications.index',
            });
        }

        if (! config('gmu.external_grants')) {
            return app(SeedGrant\DashboardController::class)->render($user);
        }

        return in_array($user->role?->name, User::RESEARCH_ROLES, true)
            ? $this->myGrants($user, $riskEngine)
            : $this->office($user, $workflow);
    }

    // ── GMU and the office roles ─────────────────────────────────────────────

    private function office(User $user, Workflow $workflow)
    {
        $seed = $user->can('manage-seed-grants') ? GmuWaiting::seed($workflow) : collect();
        $donor = GmuWaiting::donor();
        $waiting = GmuWaiting::order($seed->concat($donor));

        $seedCalls = SeedCall::where('status', 'open')->get()->filter->acceptingConceptNotes();
        $donorCalls = FundingCall::with('donor:id,name,acronym')->withCount('interests')->where('status', 'open')->get();

        $inProgress = Proposal::whereNotIn('status', ['awarded', 'declined', 'withdrawn'])
            ->with('approvals')
            ->withCount(['reviews as approved_reviews_count' => fn ($q) => $q->where('status', 'approved')->whereIn('review_type', array_keys(\App\Models\Proposal::TRACKS))])
            ->get();
        $holding = $inProgress->where('status', 'approved')->countBy(fn ($p) => DonorLook::awaiting($p));

        $awards = Award::withHealth()->with('donor:id,name,acronym')->where('status', 'active')->get()
            ->each(fn (Award $award) => $award->setAttribute('health', DonorLook::awardHealth($award)));
        $health = $awards->countBy(fn (Award $award) => $award->health[0]);

        $pending = Report::where('status', 'pending')->whereNotNull('due_date')->get();
        $overdue = $pending->filter(fn ($r) => Days::isPast($r->due_date))->sortBy('due_date');
        $dueSoon = $pending->filter(fn ($r) => ! Days::isPast($r->due_date) && Days::until($r->due_date) <= 14);

        $tiles = [
            ['Waiting on GMU', $waiting->count(), $user->can('manage-seed-grants') ? $seed->count() . ' seed grant · ' . $donor->count() . ' donor funding' : 'donor funding', 'neutral'],
            ['Open calls', $seedCalls->count() + $donorCalls->count(), $seedCalls->count() . ' seed grant · ' . $donorCalls->count() . ' donor funding', 'blue'],
            ['Proposals in progress', $inProgress->count(), collect([($holding['drcp'] ?? 0) ? $holding['drcp'] . ' with the DRCP' : null, ($holding['dg'] ?? 0) ? $holding['dg'] . ' with the DG' : null])->filter()->implode(' · ') ?: 'None waiting on sign-off', 'violet'],
            ['Active awards', $awards->count(), collect([($health['atrisk'] ?? 0) ? $health['atrisk'] . ' at risk' : null, ($health['offtrack'] ?? 0) ? $health['offtrack'] . ' off track' : null])->filter()->implode(' · ') ?: ($awards->count() ? 'All on track' : 'None yet'), 'violet'],
            ['Reports due in 14 days', $dueSoon->count(), $overdue->count() ? $overdue->count() . ' overdue since ' . DonorLook::date($overdue->first()->due_date) : 'None overdue', 'neutral'],
        ];

        $closing = $seedCalls->map(fn (SeedCall $c) => [
            'part' => 'seed', 'title' => $c->title, 'meta' => 'Concept notes close',
            'date' => $c->concept_deadline, 'url' => route('seed.calls.show', $c),
        ])->concat($donorCalls->filter(fn ($c) => $c->deadline && ! Days::isPast($c->deadline))->map(fn (FundingCall $c) => [
            'part' => 'donor', 'title' => $c->title,
            'meta' => collect([$c->donor?->name, $c->interests_count ? $c->interests_count . ' interested' : null])->filter()->implode(' · '),
            'date' => $c->deadline, 'url' => route('calls.show', $c),
        ]))->filter(fn ($row) => $row['date'])->sortBy(fn ($row) => $row['date']->timestamp)->take(5)->values();

        return view('dashboard.index', [
            'user'         => $user,
            'tiles'        => $tiles,
            'waiting'      => $waiting,
            'closing'      => $closing,
            'deliverables' => $this->deliverables(null, 60)->take(6),
            'glance'       => $this->glance($awards),
        ]);
    }

    /**
     * Donor deliverables still to send within $days, nearest first: reports, compliance
     * items and ethics renewals. For one person's awards when $awardIds is given.
     */
    private function deliverables(?Collection $awardIds, int $days): Collection
    {
        $until = now()->addDays($days)->endOfDay();
        $scope = fn ($q) => $awardIds === null ? $q : $q->whereIn('award_id', $awardIds);
        $label = fn (?Award $award) => $award ? $award->reference() . ($award->donor ? ' · ' . $award->donor->name : '') : '';

        $reports = $scope(Report::with('award.donor:id,name,acronym'))->whereIn('status', ['pending', 'rejected'])
            ->whereNotNull('due_date')->where('due_date', '<=', $until)->get()
            ->map(fn (Report $r) => ['title' => $r->title, 'detail' => $r->period_start ? DonorLook::period($r->period_start, $r->period_end) : DonorLook::reportType($r->report_type),
                'award' => $r->award, 'meta' => $label($r->award), 'date' => $r->due_date, 'late' => Days::isPast($r->due_date), 'url' => route('reports.show', $r), 'ethics' => false]);

        $items = $scope(ComplianceCalendar::with('award.donor:id,name,acronym'))->whereIn('status', ['upcoming', 'overdue'])
            ->where('due_date', '<=', $until)->get()
            ->map(fn (ComplianceCalendar $c) => ['title' => $c->title, 'detail' => ucfirst(str_replace('_', ' ', (string) $c->deliverable_type)),
                'award' => $c->award, 'meta' => $label($c->award), 'date' => $c->due_date, 'late' => Days::isPast($c->due_date), 'url' => $c->award ? route('awards.show', $c->award) : null, 'ethics' => false]);

        $ethics = $scope(EthicsRenewal::with('award.donor:id,name,acronym'))->whereNotIn('renewal_status', ['renewed', 'expired'])
            ->where('expiry_date', '<=', $until)->get()
            ->map(fn (EthicsRenewal $e) => ['title' => 'Ethics renewal', 'detail' => $e->ethics_number,
                'award' => $e->award, 'meta' => $label($e->award), 'date' => $e->expiry_date, 'late' => Days::isPast($e->expiry_date), 'url' => $e->award ? route('awards.show', $e->award) : null, 'ethics' => true]);

        return $reports->concat($items)->concat($ethics)
            ->filter(fn ($row) => $row['award'] && $row['award']->status === 'active')
            ->sortBy(fn ($row) => $row['date']->timestamp)->values();
    }

    /** Running awards with spend, time and the next thing due, the ones needing a look first. */
    private function glance(Collection $awards): Collection
    {
        $order = ['offtrack' => 0, 'atrisk' => 1, 'closeout' => 2, 'ontrack' => 3];
        $next = $this->deliverables($awards->pluck('id'), 3650)->groupBy(fn ($row) => $row['award']->id);

        return $awards->sortBy(fn (Award $award) => $order[$award->health[0]] ?? 4)->take(6)->map(fn (Award $award) => [
            'award' => $award,
            'spent' => (int) round($award->burnRate()),
            'time'  => DonorLook::timeUsed($award),
            'next'  => $award->overdue_reports_count ? 'Report overdue' : (($first = $next->get($award->id)?->first()) ? DonorLook::date($first['date']) : '—'),
        ])->values();
    }

    // ── Staff: My grants ─────────────────────────────────────────────────────

    private function myGrants(User $user, ComplianceRiskEngine $riskEngine)
    {
        $awards = Award::withHealth()->with('donor:id,name,acronym')
            ->where('status', 'active')
            ->whereHas('proposal', fn ($q) => $q->where('lead_pi_id', $user->id)
                ->orWhereHas('teamMembers', fn ($t) => $t->where('user_id', $user->id)))
            ->get()
            ->each(fn (Award $award) => $award->setAttribute('health', DonorLook::awardHealth($award)));

        $deliverables = $this->deliverables($awards->pluck('id'), 3650);
        $soon = $deliverables->filter(fn ($row) => ! $row['late'] && Days::until($row['date']) <= 30);
        $late = $deliverables->where('late', true);

        $flags = $awards->flatMap(fn (Award $award) => $riskEngine->analyse($award))->whereIn('level', ['high', 'medium'])->values();

        $currencies = $awards->pluck('currency')->unique();
        $managed = $awards->isEmpty() ? null
            : ($currencies->count() === 1 ? DonorLook::money($awards->sum('total_budget'), $currencies->first())
                : DonorLook::money($awards->sum('base_total_budget'), \App\Support\Money::base()));

        $tiles = [
            [$awards->count() === 1 ? 'My active award' : 'My active awards', $awards->count(), $managed ? $managed . ' under management' : 'None yet', 'blue'],
            ['Due within 30 days', $soon->count(), $soon->isNotEmpty() ? $soon->take(2)->pluck('title')->implode(' and ') : 'Nothing due', 'neutral'],
            ['Overdue', $late->count(), $late->isNotEmpty() ? $late->take(2)->pluck('title')->implode(' and ') : 'Nothing late', 'neutral'],
            ['Compliance flags', $flags->count(), $flags->first()['message'] ?? 'Nothing flagged', 'neutral'],
        ];

        // Seed grant applications and donor proposals the person leads, side by side.
        $seed = SeedApplication::with(['call', 'rounds'])->where('pi_id', $user->id)->latest('id')->get()
            ->map(function (SeedApplication $a) {
                $task = ApplicantView::task($a);
                $words = ['revise' => 'Respond to the reviewers', 'draft' => 'Submit the concept note', 'proposal' => 'Submit the full proposal', 'agreement' => 'Accept your agreement'];

                return ['part' => 'seed', 'title' => $a->title, 'meta' => $a->reference . ' · ' . $a->call?->title,
                    'url' => route('seed.applications.show', $a), 'application' => $a, 'proposal' => null,
                    'next' => $task ? $words[$task[4]] . ($task[1] ? ' by ' . DonorLook::date($task[1]) : '') : ($a->submissionClosed() ? 'Deadline passed: see why' : null),
                    'nextUrl' => $task ? route($task[4] === 'agreement' ? 'seed.applications.agreement' : 'seed.applications.edit', $a) : ($a->submissionClosed() ? route('seed.applications.show', $a) : null)];
            });
        $donor = Proposal::with('fundingCall.donor:id,name,acronym', 'approvals')
            ->withCount(['reviews as approved_reviews_count' => fn ($q) => $q->where('status', 'approved')->whereIn('review_type', array_keys(\App\Models\Proposal::TRACKS))])
            ->where('lead_pi_id', $user->id)->where('status', '!=', 'withdrawn')->latest('id')->get()
            ->map(function (Proposal $p) {
                $next = match (true) {
                    $p->isWithTeam() && $p->returned_at !== null => 'Revise and send it back to GMU',
                    $p->isWithTeam()                             => 'Build the team and send it to GMU',
                    default                                      => null,
                };

                return ['part' => 'donor', 'title' => $p->title, 'meta' => $p->reference() . ' · ' . ($p->fundingCall?->donor?->name ?? 'No donor'),
                    'url' => route('proposals.show', $p), 'application' => null, 'proposal' => $p,
                    'next' => $next, 'nextUrl' => $next ? route('proposals.show', $p) : null];
            });

        $calls = SeedCall::where('status', 'open')->get()->filter->acceptingConceptNotes()
            ->map(fn (SeedCall $c) => ['part' => 'seed', 'title' => $c->title, 'meta' => 'Concept notes close ' . DonorLook::date($c->concept_deadline), 'url' => route('seed.calls.show', $c), 'date' => $c->concept_deadline])
            ->concat(FundingCall::with('donor:id,name,acronym')->where('status', 'open')->get()
                ->filter(fn (FundingCall $c) => $c->interestOpen()) // opened, and still taking interest
                ->map(fn (FundingCall $c) => ['part' => 'donor', 'title' => $c->title, 'meta' => collect([$c->donor?->name, $c->interest_deadline ? 'interest closes ' . DonorLook::date($c->interest_deadline) : ($c->deadline ? 'closes ' . DonorLook::date($c->deadline) : null)])->filter()->implode(' · '), 'url' => route('calls.show', $c), 'date' => $c->interest_deadline ?? $c->deadline]))
            ->sortBy(fn ($row) => $row['date']?->timestamp ?? PHP_INT_MAX)->take(5)->values();

        return view('dashboard.researcher', [
            'user'         => $user,
            'centre'       => $user->researcherProfile?->research_center ?: $user->research_center,
            'tiles'        => $tiles,
            'applications' => $seed->concat($donor)->values(),
            'deliverables' => $deliverables->take(8),
            'awards'       => $awards,
            'calls'        => $calls,
        ]);
    }
}
