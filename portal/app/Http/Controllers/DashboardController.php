<?php

namespace App\Http\Controllers;

use App\Http\Controllers\DonorFunding\ApprovalsController as DonorApprovals;
use App\Http\Controllers\SeedGrant\ApprovalsController;
use App\Models\Award;
use App\Models\ComplianceCalendar;
use App\Models\EthicsRenewal;
use App\Models\FundingCall;
use App\Models\Proposal;
use App\Models\Report;
use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Models\User;
use App\Services\SeedGrant\Workflow;
use App\Support\ApplicantView;
use App\Support\Days;
use App\Support\DeskWork;
use App\Support\DonorLook;
use App\Support\GmuDesk;
use App\Support\GmuWaiting;
use App\Support\SeedGrant as S;
use App\Support\StaffDesk;
use App\Support\StaffNav;
use Illuminate\Support\Collection;

/**
 * The home page. While the donor funding part is switched off, everyone lands on
 * the seed grant dashboard. With it on, the owner's external grant pages design
 * puts both parts on one page, each row marked with its part. GMU and the other
 * office roles get GMU's desk, with or without the donor part: what waits on them in
 * piles, where applications stand, reviewers, dates ahead and awards. Staff get
 * "My grants" (their applications and proposals, deliverables, awards and open
 * calls). The two processes stay separate: this page only reads them side by side.
 */
class DashboardController extends Controller
{
    public function index(Workflow $workflow)
    {
        $user = auth()->user();

        if (\App\Support\RoleSwitch::startsAtReviews($user)) {
            return redirect()->to(\App\Support\RoleSwitch::reviewsUrl($user));
        }

        // The System administrator has no grant pages: People and roles is their home.
        if ($user->isSystemAdmin()) {
            return redirect()->route('admin.users.index');
        }

        // Staff: what is happening in the portal, theirs or not; their own work is on My grants.
        if (StaffNav::isStaff($user)) {
            return $this->staff($user);
        }

        if (config('gmu.external_grants') && in_array($level = ApprovalsController::levelFor($user), ['drcp', 'dg'], true)) {
            return $this->approver($user, $level);
        }

        return config('gmu.external_grants')
            ? $this->office($user, $workflow)
            : app(SeedGrant\DashboardController::class)->render($user);
    }

    /** My grants: a staff member's own applications, proposals and awards. */
    public function mine()
    {
        $user = auth()->user();
        if (! StaffNav::isStaff($user)) {
            return redirect()->route('dashboard');
        }

        return config('gmu.external_grants') ? $this->myGrants($user) : app(SeedGrant\DashboardController::class)->render($user);
    }

    private function staff(User $user)
    {
        $calls = StaffDesk::openCalls();

        return view('dashboard.staff', [
            'user'     => $user,
            'donor'    => StaffDesk::donor(),
            'calls'    => $calls,
            'timeline' => StaffDesk::timeline($calls),
            'mine'     => StaffNav::applications($user),
            'standing' => StaffDesk::standing(),
            'news'     => StaffDesk::news(),
            'funded'   => StaffDesk::funded(),
        ]);
    }

    /** The DRCP and the Director General: only what waits for their approval, from both parts. */
    private function approver(User $user, string $level)
    {
        $internal = SeedApplication::with(['pi:id,name', 'budgetItems', 'call:id,title'])->where('status', ApprovalsController::QUEUE_STATUS[$level])
            ->where('pi_id', '!=', $user->id)->oldest('updated_at')->get();

        return view('dashboard.approver', ['level' => $level, 'internal' => $internal,
            'donor' => DonorApprovals::waiting($user), 'settle' => DonorApprovals::toSettle($user)]);
    }

    // ── GMU and the office roles ─────────────────────────────────────────────

    /**
     * GMU's desk (App\Support\GmuDesk). The seed grant half is for those who run it; the donor
     * half shows while that part is switched on.
     */
    public function office(User $user, Workflow $workflow)
    {
        $donor = (bool) config('gmu.external_grants');
        $applications = collect();
        if ($runsSeed = $user->can('manage-seed-grants')) {
            $workflow->releaseOverdue();
            $applications = GmuDesk::applications();
        }

        $piles = GmuDesk::piles(GmuWaiting::seed($workflow, $applications)->concat($donor ? GmuWaiting::donor() : [])->concat($user->can('create', FundingCall::class) ? GmuWaiting::found() : []));
        $rows = $piles->pluck('rows')->flatten(1);

        $seedCalls = SeedCall::where('status', 'open')->get()->filter->acceptingConceptNotes();
        $donorCalls = $donor ? FundingCall::with('donor:id,name,acronym')->withCount('interests')->where('status', 'open')->get() : collect();

        $closing = $seedCalls->map(fn (SeedCall $c) => [
            'part' => 'seed', 'title' => $c->title, 'meta' => 'Concept notes close', 'late' => false,
            'date' => $c->concept_deadline, 'url' => route('seed.calls.show', $c),
        ])->concat($donorCalls->filter(fn ($c) => $c->deadline && ! Days::isPast($c->deadline))->map(fn (FundingCall $c) => [
            'part' => 'donor', 'title' => $c->title, 'late' => false,
            'meta' => collect(['Call closes', $c->donor?->name, $c->interests_count ? $c->interests_count . ' interested' : null])->filter()->implode(' · '),
            'date' => $c->deadline, 'url' => route('calls.show', $c),
        ]))->filter(fn ($row) => $row['date']);
        // A late report is already in a pile; other late deliverables show only here. One award's
        // coming ethics renewals share a row, so they never push the calls off the list.
        $deliverables = $donor ? $this->deliverables(null, 60)->map(fn ($row) => [
            'part' => 'donor', 'title' => $row['title'] . ($row['ethics'] && $row['detail'] ? ', ' . $row['detail'] : ''),
            'meta' => $row['meta'], 'date' => $row['date'], 'url' => $row['url'], 'late' => $row['late'], 'report' => $row['report'], 'ethics' => $row['ethics'],
        ])->reject(fn ($row) => $row['late'] && $row['report'])
            ->groupBy(fn ($row, $i) => $row['ethics'] && ! $row['late'] ? 'ethics ' . $row['url'] : $i)
            ->map(fn ($same) => $same->count() === 1 ? $same->first() : ['title' => $same->count() . ' ethics renewals, the first on this date'] + $same->sortBy('date')->first())->values() : collect();

        $awards = $donor ? Award::withHealth()->with('donor:id,name,acronym')->where('status', 'active')->get()
            ->each(fn (Award $award) => $award->setAttribute('health', DonorLook::awardHealth($award))) : null;

        $first = $piles->has(request('pile')) ? request('pile') : GmuDesk::first($piles);

        return view('dashboard.index', [
            'user'      => $user,
            'runsSeed'  => $runsSeed,
            'donor'     => $donor,
            'piles'     => DeskWork::prepare($piles, $applications, $workflow),
            'open'      => $first,
            'late'      => $rows->where('late', true)->count(),
            'counts'    => $rows->countBy('part'),
            'standing'  => $runsSeed ? GmuDesk::standing($applications, $workflow) : null,
            'reviewers' => $runsSeed ? GmuDesk::reviewers($applications) : null,
            'openCalls' => ['seed' => $seedCalls->count(), 'donor' => $donorCalls->count()],
            'ahead'     => $closing->concat($deliverables)->sortBy(fn ($row) => $row['date']->timestamp)->values(),
            'glance'    => $awards === null ? null : $this->glance($awards),
        ] + \App\Services\CallFinder::forGmu($user));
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
                'award' => $r->award, 'meta' => $label($r->award), 'date' => $r->due_date, 'late' => Days::isPast($r->due_date), 'url' => route('reports.show', $r), 'ethics' => false, 'report' => true]);

        $items = $scope(ComplianceCalendar::with('award.donor:id,name,acronym'))->whereIn('status', ['upcoming', 'overdue'])
            ->where('due_date', '<=', $until)->get()
            ->map(fn (ComplianceCalendar $c) => ['title' => $c->title, 'detail' => ucfirst(str_replace('_', ' ', (string) $c->deliverable_type)),
                'award' => $c->award, 'meta' => $label($c->award), 'date' => $c->due_date, 'late' => Days::isPast($c->due_date), 'url' => $c->award ? route('awards.show', $c->award) : null, 'ethics' => false, 'report' => false]);

        $ethics = $scope(EthicsRenewal::with('award.donor:id,name,acronym'))->whereNotIn('renewal_status', ['renewed', 'expired'])
            ->where('expiry_date', '<=', $until)->get()
            ->map(fn (EthicsRenewal $e) => ['title' => 'Ethics renewal', 'detail' => $e->ethics_number,
                'award' => $e->award, 'meta' => $label($e->award), 'date' => $e->expiry_date, 'late' => Days::isPast($e->expiry_date), 'url' => $e->award ? route('awards.show', $e->award) : null, 'ethics' => true, 'report' => false]);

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

    private function myGrants(User $user)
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

        $currencies = $awards->pluck('currency')->unique();
        $managed = $awards->isEmpty() ? null
            : ($currencies->count() === 1 ? DonorLook::money($awards->sum('total_budget'), $currencies->first())
                : DonorLook::money($awards->sum('base_total_budget'), \App\Support\Money::base()));

        // What to know about their awards at a glance; nothing here before they hold one.
        $tiles = $awards->isEmpty() ? [] : [
            [$awards->count() === 1 ? 'My active award' : 'My active awards', $awards->count(), $managed . ' under management', 'plain'],
            ['Due within 30 days', $soon->count(), $soon->isNotEmpty() ? $soon->take(2)->pluck('title')->implode(' and ') : 'Nothing due', $soon->isNotEmpty() ? 'warn' : 'plain'],
            ['Overdue', $late->count(), $late->isNotEmpty() ? $late->take(2)->pluck('title')->implode(' and ') : 'Nothing late', $late->isNotEmpty() ? 'danger' : 'plain'],
        ];

        // Seed grant applications and donor proposals the person leads, those that need them first.
        $seed = SeedApplication::with(['call', 'rounds'])->where('pi_id', $user->id)->latest('id')->get()->map(fn (SeedApplication $a) => StaffDesk::seedRow($a));
        $donor = Proposal::with('fundingCall.donor:id,name,acronym', 'approvals', 'leadPi:id,name')
            ->withCount(['reviews as approved_reviews_count' => fn ($q) => $q->where('status', 'approved'),
                'reviews as revision_reviews_count' => fn ($q) => $q->where('status', 'needs_revision'),
                'approvals as returned_approvals_count' => fn ($q) => $q->where('status', 'returned')])
            ->where('lead_pi_id', $user->id)->where('status', '!=', 'withdrawn')
            ->whereDoesntHave('award', fn ($q) => $q->where('status', 'active')) // shown as an award instead
            ->latest('id')->get()->map(fn (Proposal $p) => StaffDesk::donorRow($p));
        $applying = \App\Support\DonorNext::mine($user)->map(fn ($a) => \App\Support\DonorNext::row($a, $user));
        $rows = $seed->toBase()->concat($applying)->concat($donor)->sortBy(fn ($row) => $row['needs'] ? 0 : ($row['over'] ? 2 : 1))->values();

        // What else they could apply to: not the seed grant calls they are already in.
        $in = $seed->map(fn ($row) => $row['application']->seed_call_id)->all();
        $calls = StaffDesk::openCalls()->reject(fn ($c) => ($c['part'] === 'seed' && in_array($c['id'], $in, true)) || ($c['part'] === 'donor' && $applying->contains('call', $c['id'])))->take(3)->values();

        return view('dashboard.researcher', [
            'user'         => $user,
            'centre'       => $user->researcherProfile?->research_center ?: $user->research_center,
            'tiles'        => $tiles,
            'applications' => $rows,
            'deliverables' => $deliverables->take(6),
            'late'         => $late->count(),
            'awards'       => $awards,
            'calls'        => $calls,
        ]);
    }
}
