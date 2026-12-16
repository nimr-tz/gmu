<?php

namespace App\Support;

use App\Models\Award;
use App\Models\CallInterest;
use App\Models\FundingCall;
use App\Models\Proposal;
use App\Models\Report;
use App\Models\Seed\SeedApplication;
use App\Services\SeedGrant\Workflow;
use App\Support\SeedGrant as S;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What waits on GMU, from both parts of the portal, for the home page and the
 * weekly digest: one list in plain words, each row marked with its part. The two
 * processes stay separate; this only reads them. Each row: part, title, meta, url,
 * action, date (due), since (for ordering), late, when (a badge instead of a date).
 */
final class GmuWaiting
{
    /** Seed grant applications waiting on GMU, in GmuNext's words. */
    public static function seed(Workflow $workflow): Collection
    {
        $words = ['Screen' => 'Screen the concept note', 'Send to reviewers' => 'Send to the reviewers'];

        return SeedApplication::with(['pi:id,name', 'call', 'rounds.reviews', 'assignments'])
            ->where('status', '!=', S::DRAFT)->get()
            ->map(function (SeedApplication $a) use ($workflow, $words) {
                if (! $step = GmuNext::step($a, $workflow)) {
                    return null;
                }
                $round = $a->openRound();

                return [
                    'part'   => 'seed',
                    'title'  => $a->title,
                    'meta'   => $a->reference . ' · ' . $a->pi?->name,
                    'url'    => $step[2] ? route('seed.ranking', ['call' => $a->seed_call_id]) : $a->gmuUrl(),
                    'action' => $words[$step[0]] ?? $step[0],
                    'date'   => $round?->due_at,
                    // Without a review deadline, the oldest waiting comes first.
                    'since'  => $round?->due_at ?? $a->updated_at,
                    'late'   => $step[1] === 'danger',
                    'when'   => null,
                ];
            })->filter()->values();
    }

    /** Donor funding work waiting on GMU: reports, proposals, interest in calls and closeouts. */
    public static function donor(): Collection
    {
        $rows = collect();
        $label = fn (Award $award) => $award->reference() . ' · ' . ($award->donor?->name ?? 'No donor');

        Report::with('award.donor:id,name,acronym')
            ->whereIn('status', ['pending', 'submitted', 'under_review', 'approved'])
            ->whereNull('sent_to_donor_on')->get()
            ->each(function (Report $report) use ($rows, $label) {
                [$key] = DonorLook::reportStatus($report);
                $action = ['overdue' => 'Chase the lead PI for the overdue report', 'gmureview' => 'Review the report', 'ready' => 'Send it to the donor'][$key] ?? null;
                if ($action && $report->award) {
                    $rows->push(['part' => 'donor', 'title' => $report->title, 'meta' => $label($report->award), 'url' => route('reports.show', $report),
                        'action' => $action, 'date' => $report->due_date, 'late' => Days::isPast($report->due_date), 'when' => null]);
                }
            });

        // Proposals: what the coordinator has to do next (the owner, 14 Dec 2026).
        Proposal::with('fundingCall.donor:id,name,acronym', 'approvals', 'reviews')
            ->withCount(['reviewEntries as unforwarded_count' => fn ($q) => $q->whereNull('proposal_forward_id')])
            ->whereIn('status', ['concept', 'under_development', 'internal_review', 'approved'])->get()
            ->each(function (Proposal $proposal) use ($rows) {
                $action = match (true) {
                    $proposal->unforwarded_count > 0              => 'Read the comments and forward them to the PI',
                    $proposal->isWithGmu()                        => $proposal->isReviewComplete() ? 'Send it to the DRCP or the reviewers' : 'Send it to the reviewers',
                    $proposal->status === 'internal_review' && $proposal->isReviewComplete() => 'Send it to the DRCP',
                    $proposal->status === 'internal_review'       => 'Waiting on the internal reviews',
                    $proposal->status === 'approved' && DonorLook::awaiting($proposal) === null => 'Submit it to the donor',
                    default                                       => null,
                };
                if ($action) {
                    $rows->push(['part' => 'donor', 'title' => $proposal->title, 'meta' => $proposal->reference() . ' · ' . ($proposal->fundingCall?->donor?->name ?? 'No donor'),
                        'url' => route('proposals.show', $proposal), 'action' => $action, 'date' => $proposal->fundingCall?->deadline, 'late' => false, 'when' => null]);
                }
            });

        // Calls with interest and places left: the coordinator selects the PI.
        $interest = CallInterest::where('status', 'pending')->selectRaw('funding_call_id, count(*) as total')->groupBy('funding_call_id')->pluck('total', 'funding_call_id');
        FundingCall::where('status', 'open')->whereIn('id', $interest->keys())->get()
            ->filter(fn (FundingCall $call) => $call->placesLeft() > 0)
            ->each(fn (FundingCall $call) => $rows->push(['part' => 'donor', 'title' => $call->title,
                'meta' => $call->reference() . ' · ' . $interest[$call->id] . ' staff interested', 'url' => route('calls.show', $call),
                'action' => 'Select the PI', 'date' => $call->deadline, 'late' => false, 'when' => null]));

        Award::with('donor:id,name,acronym')->where('status', 'active')->get()
            ->filter(fn (Award $award) => DonorLook::awardEnded($award))
            ->each(fn (Award $award) => $rows->push(['part' => 'donor', 'title' => $award->title,
                'meta' => $award->reference() . ' · ended ' . DonorLook::date($award->end_date), 'url' => route('awards.closeout', $award),
                'action' => 'Start closeout', 'date' => $award->end_date, 'late' => false,
                'when' => 'Ended ' . Days::overdueBy($award->end_date) . ' ' . Str::plural('day', Days::overdueBy($award->end_date)) . ' ago']));

        return $rows;
    }

    /** Late first, then oldest and nearest first. */
    public static function order(Collection $rows): Collection
    {
        return $rows->sortBy(fn ($row) => [$row['late'] ? 0 : 1, ($row['since'] ?? $row['date'])?->timestamp ?? PHP_INT_MAX])->values();
    }
}
