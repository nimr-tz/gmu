<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Award;
use App\Models\Proposal;
use App\Models\Report;
use App\Models\SubAward;
use App\Services\AuditReadinessScore;
use App\Support\DonorLook;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Portfolio analytics for donor funding, from the owner's "Analytics" board:
 * six key figures, then where proposals and awards stand, who funds us,
 * how reliably reports go out, spend against time, and recent activity.
 * Money is summed in the reporting currency, at each award's booked rate.
 */
class AnalyticsController extends Controller
{
    /** The pipeline stages the board draws, in order, and the statuses each covers. */
    private const STAGES = [
        'In development'  => ['concept', 'under_development'],
        'Internal review' => ['internal_review'],
        'In clearance'    => ['approved'],
        'With donor'      => ['submitted'],
        'Awarded'         => ['awarded'],
        'Not funded'      => ['declined'],
    ];

    /** The records whose changes count as donor-funding activity: seed grants and accounts stay out. */
    private const DONOR_RECORDS = [
        \App\Models\Donor::class, \App\Models\FundingCall::class, Proposal::class, \App\Models\ProposalApproval::class,
        Award::class, \App\Models\AwardAmendment::class, \App\Models\AwardCloseout::class, \App\Models\Expenditure::class,
        Report::class, SubAward::class, \App\Models\LibraryItem::class,
    ];

    public function index()
    {
        $base = Money::base();

        $awards = Award::withHealth()
            ->withSum('budgets as base_allocated_total', 'base_allocated_amount')
            ->withSum('budgets as base_spent_total', 'base_spent_amount')
            ->with('donor:id,name,acronym')
            ->get()
            ->each(fn (Award $award) => $award->setAttribute('health', DonorLook::awardHealth($award)));

        $active = $awards->where('status', 'active');
        $running = $active->reject(fn (Award $award) => DonorLook::awardEnded($award));
        $ended = $active->filter(fn (Award $award) => DonorLook::awardEnded($award));

        $overdue = Report::with('award:id,created_at')
            ->where('status', 'pending')
            ->whereNotNull('due_date')
            ->get()
            ->filter(fn (Report $report) => DonorLook::reportStatus($report)[0] === 'overdue');

        $decided = Proposal::decided()->count();
        $funded = Proposal::funded()->count();
        $partners = SubAward::whereIn('status', ['active', 'completed']);

        $kpis = [
            'managed'        => (float) $active->sum('base_total_budget'),
            'managed_count'  => $active->count(),
            'decided'        => $decided,
            'funded'         => $funded,
            'success_rate'   => $decided ? (int) round($funded / $decided * 100) : null,
            'readiness'      => app(AuditReadinessScore::class)->portfolioAverage(),
            'partners'       => (float) (clone $partners)->sum('base_amount'),
            'partners_count' => (clone $partners)->count(),
            'overdue'        => $overdue->count(),
            'overdue_refs'   => $this->references($overdue->pluck('award')->filter()->unique('id')),
            'closeout'       => $ended->count(),
            'closeout_refs'  => $this->references($ended),
        ];

        $firstYear = $awards->pluck('start_date')->filter()->min()?->year;
        $span = $firstYear && $firstYear < now()->year ? $firstYear . ' to ' . now()->year : (string) now()->year;

        return view('analytics.index', [
            'base'      => $base,
            'span'      => $span,
            'kpis'      => $kpis,
            'stages'    => $this->stages(),
            'health'    => $this->health($awards),
            'donors'    => $this->donors($awards),
            'onTime'    => $this->onTime(),
            'spend'     => $this->spend($running),
            'perYear'   => $awards->filter(fn (Award $award) => $award->start_date)
                               ->groupBy(fn (Award $award) => $award->start_date->format('Y'))
                               ->map->count()
                               ->sortKeys(),
            'activity'  => ActivityLog::with(['user:id,name', 'subject'])
                               ->whereIn('model_type', self::DONOR_RECORDS)
                               ->orderByDesc('created_at')->limit(6)->get(),
        ]);
    }

    /** "AW-2025-004, AW-2025-007", or null when there are none. */
    private function references(Collection $awards): ?string
    {
        if ($awards->isEmpty()) {
            return null;
        }
        $refs = $awards->take(2)->map(fn (Award $award) => $award->reference());

        return $refs->implode(', ') . ($awards->count() > 2 ? ' and ' . ($awards->count() - 2) . ' more' : '');
    }

    /** Proposal counts per pipeline stage; withdrawn proposals are left out. */
    private function stages(): array
    {
        $byStatus = Proposal::select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status');

        return collect(self::STAGES)
            ->map(fn (array $statuses) => (int) collect($statuses)->sum(fn ($status) => $byStatus[$status] ?? 0))
            ->all();
    }

    /** Award counts by health, active and ended; stopped awards only when there are any. */
    private function health(Collection $awards): array
    {
        $counts = $awards->countBy(fn (Award $award) => $award->health[0]);
        $rows = [
            'On track'          => $counts['ontrack'] ?? 0,
            'At risk'           => $counts['atrisk'] ?? 0,
            'Off track'         => $counts['offtrack'] ?? 0,
            'Awaiting closeout' => $counts['closeout'] ?? 0,
        ];
        if ($counts['stopped'] ?? 0) {
            $rows['Suspended or terminated'] = $counts['stopped'];
        }

        return $rows;
    }

    /** Total award value per donor, largest first, top eight. */
    private function donors(Collection $awards): array
    {
        return $awards->groupBy('donor_id')
            ->map(fn (Collection $group) => [
                'label'  => $group->first()->donor?->acronym ?: ($group->first()->donor?->name ?? 'Unknown donor'),
                'amount' => (float) $group->sum('base_total_budget'),
            ])
            ->sortByDesc('amount')
            ->take(8)
            ->values()
            ->all();
    }

    /**
     * Share of reports sent to the donor by their due date, for the last four
     * calendar quarters. A report counts once its due day has ended or it has
     * been sent; one still unsent after its due day counts as late.
     */
    private function onTime(): array
    {
        $start = now()->startOfQuarter()->subQuarters(3);
        $reports = Report::whereNotNull('due_date')
            ->where('due_date', '>=', $start->toDateString())
            ->where('due_date', '<=', now()->endOfQuarter()->toDateString())
            ->get(['due_date', 'sent_to_donor_on']);

        $quarters = [];
        for ($i = 0; $i < 4; $i++) {
            $from = $start->copy()->addQuarters($i);
            $label = 'Q' . $from->quarter . ' ' . $from->year;
            $counted = $reports->filter(function (Report $report) use ($from) {
                $due = Carbon::parse($report->due_date);

                return $due->betweenIncluded($from, $from->copy()->endOfQuarter())
                    && ($report->sent_to_donor_on || $due->copy()->endOfDay()->isPast());
            });
            $sent = $counted->filter(fn (Report $report) => $report->sent_to_donor_on
                && $report->sent_to_donor_on->lte($report->due_date));

            $quarters[$label] = $counted->count() ? (int) round($sent->count() / $counted->count() * 100) : null;
        }

        return $quarters;
    }

    /** Running awards' spend against the share of their time used, most spent first. */
    private function spend(Collection $running): array
    {
        return $running->map(function (Award $award) {
            $allocated = (float) $award->base_allocated_total;

            return [
                'award' => $award,
                'spent' => $allocated > 0 ? (int) round((float) $award->base_spent_total / $allocated * 100) : 0,
                'time'  => DonorLook::timeUsed($award),
            ];
        })->sortByDesc('spent')->values()->all();
    }
}
