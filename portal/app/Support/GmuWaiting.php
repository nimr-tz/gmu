<?php

namespace App\Support;

use App\Http\Controllers\DonorFunding\OfficeController;
use App\Models\Award;
use App\Models\CallInterest;
use App\Models\CallTip;
use App\Models\DonorApplication;
use App\Models\FoundCall;
use App\Models\FundingCall;
use App\Models\Proposal;
use App\Models\Report;
use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Services\SeedGrant\Workflow;
use App\Support\SeedGrant as S;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What waits on GMU, from both parts of the portal, for the home page and the
 * weekly digest: one list in plain words, each row marked with its part. The two
 * processes stay separate; this only reads them. Each row: part, pile (GmuDesk::PILES),
 * model (the record itself), title, meta, url, action, date (due), since (for ordering), late, when (a badge
 * instead of a date); a seed grant row also has its call, reference and person.
 */
final class GmuWaiting
{
    /** Which pile each of GmuNext's steps belongs to. */
    private const SEED_PILES = [
        'Screen' => 'screen', 'Pick reviewers' => 'reviewers', 'Pick a reviewer' => 'replace', 'Mark mentorship' => 'mentorship',
        'Decide' => 'decide', 'Assign reviewers' => 'proposals', 'Send to reviewers' => 'proposals', 'Reassign: conflict' => 'reassign',
        'Review overdue' => 'overdue', 'Sign off in ranking' => 'ranking', 'Issue agreement' => 'agreement', 'Upload signed copy' => 'signed',
    ];

    /** Seed grant applications waiting on GMU, in GmuNext's words. */
    public static function seed(Workflow $workflow, ?Collection $applications = null): Collection
    {
        $words = ['Screen' => 'Screen the concept note', 'Send to reviewers' => 'Send to the reviewers'];

        $applications ??= SeedApplication::with(['pi:id,name', 'call', 'rounds.reviews', 'assignments'])->get();

        return $applications
            ->where('status', '!=', S::DRAFT)
            ->reject(fn (SeedApplication $a) => $a->pi_id === auth()->id())   // someone else handles their own
            ->map(function (SeedApplication $a) use ($workflow, $words) {
                if (! $step = GmuNext::step($a, $workflow)) {
                    return null;
                }
                $round = $a->openRound();
                // A place left empty has waited since its reviewer left, and is not late: nobody missed a date.
                $left = $a->leftPlaces()->min('removed_at');

                return [
                    'part'   => 'seed',
                    'pile'   => self::SEED_PILES[$step[0]] ?? 'round',   // "Decide round 2"
                    'model'  => $a,
                    'call'   => $a->call,
                    'reference' => $a->reference,
                    'person' => $a->pi?->name,
                    'title'  => $a->title,
                    'meta'   => $a->reference . ' · ' . $a->pi?->name,
                    'url'    => $step[2] ? route('seed.ranking', ['call' => $a->seed_call_id, 'stage' => 'proposal', 'open' => $a->id]) : $a->gmuUrl(),
                    'action' => $words[$step[0]] ?? $step[0],
                    'date'   => $round?->due_at,
                    // Without a review deadline, the oldest waiting comes first.
                    'since'  => $left ?? $round?->due_at ?? $a->updated_at,
                    'late'   => $step[1] === 'danger' && $step[0] !== 'Pick a reviewer',
                    'when'   => null,
                ];
            })->filter()->values()->toBase()->concat(self::release($applications));
    }

    /** Calls whose concept notes are all reviewed and whose shortlist is picked, for GMU to release the results; one row for each call. */
    private static function release(Collection $applications): Collection
    {
        return $applications->filter(fn (SeedApplication $a) => $a->heldResult() !== null)->pluck('call')->unique('id')
            ->map(fn (SeedCall $call) => Shortlist::of($call, $applications))
            ->filter(fn (Shortlist $list) => $list->ready() && ! (auth()->user() && $list->hasOwnOf(auth()->user())))
            ->map(fn (Shortlist $list) => ['part' => 'seed', 'pile' => 'release', 'model' => $list->call, 'call' => $list->call, 'reference' => $list->call->code,
                'person' => null, 'title' => $list->call->title, 'meta' => $list->call->code, 'url' => route('seed.shortlist', $list->call), 'action' => 'Release the results',
                'date' => null, 'since' => $list->held()->max('shortlist_at'), 'late' => false, 'when' => null, 'list' => $list])
            ->values()->toBase();
    }

    /** Donor funding work waiting on GMU: reports, proposals, interest in calls and closeouts. */
    public static function donor(): Collection
    {
        // Applications are GMU's own work, a consortium's most of all: no other office sees them here.
        $rows = auth()->user() && ! auth()->user()->can('manage-donors') ? collect() : self::applying();
        $label = fn (Award $award) => $award->reference() . ' · ' . ($award->donor?->name ?? 'No donor');

        Report::with('award.donor:id,name,acronym')
            ->whereIn('status', ['pending', 'submitted', 'under_review', 'approved'])
            ->whereNull('sent_to_donor_on')->get()
            ->each(function (Report $report) use ($rows, $label) {
                [$key] = DonorLook::reportStatus($report);
                [$action, $pile] = ['overdue' => ['Chase the lead PI for the overdue report', 'chase'], 'gmureview' => ['Review the report', 'report'], 'ready' => ['Send it to the donor', 'send']][$key] ?? [null, null];
                if ($action && $report->award) {
                    $rows->push(['part' => 'donor', 'pile' => $pile, 'model' => $report, 'title' => $report->title, 'meta' => $label($report->award), 'url' => route('reports.show', $report),
                        'action' => $action, 'date' => $report->due_date, 'late' => Days::isPast($report->due_date), 'when' => null]);
                }
            });

        Proposal::with('fundingCall.donor:id,name,acronym', 'approvals', 'reviews.reviewer:id,name', 'leadPi:id,name')
            ->withCount(['reviews as approved_reviews_count' => fn ($q) => $q->where('status', 'approved')])
            ->whereIn('status', ['internal_review', 'approved'])->get()
            ->each(function (Proposal $proposal) use ($rows) {
                $action = $proposal->status === 'internal_review' ? 'Finish the internal review'
                    : (DonorLook::reviewsDone($proposal) >= 3 && DonorLook::awaiting($proposal) === null ? 'Submit it to the donor' : null);
                if ($action) {
                    $rows->push(['part' => 'donor', 'pile' => $proposal->status === 'internal_review' ? 'internal' : 'submit', 'model' => $proposal, 'title' => $proposal->title, 'meta' => $proposal->reference() . ' · ' . ($proposal->fundingCall?->donor?->name ?? 'No donor'),
                        'url' => route('proposals.show', $proposal), 'action' => $action, 'date' => $proposal->fundingCall?->deadline, 'late' => false, 'when' => null]);
                }
            });

        $interest = CallInterest::where('status', 'pending')->selectRaw('funding_call_id, count(*) as total')->groupBy('funding_call_id')->pluck('total', 'funding_call_id');
        FundingCall::where('status', 'open')->whereIn('id', $interest->keys())->get()
            ->each(fn (FundingCall $call) => $rows->push(['part' => 'donor', 'pile' => 'team', 'model' => $call, 'title' => $call->title,
                'meta' => $call->reference() . ' · ' . $interest[$call->id] . ' staff interested', 'url' => route('calls.show', $call),
                'action' => 'Select the proposal team', 'date' => $call->deadline, 'late' => false, 'when' => null]));

        Award::with('donor:id,name,acronym')->where('status', 'active')->get()
            ->filter(fn (Award $award) => DonorLook::awardEnded($award))
            ->each(fn (Award $award) => $rows->push(['part' => 'donor', 'pile' => 'closeout', 'model' => $award, 'title' => $award->title,
                'meta' => $award->reference() . ' · ended ' . DonorLook::date($award->end_date), 'url' => route('awards.closeout', $award),
                'action' => 'Start closeout', 'date' => $award->end_date, 'late' => false,
                'when' => 'Ended ' . Days::overdueBy($award->end_date) . ' ' . Str::plural('day', Days::overdueBy($award->end_date)) . ' ago']));

        return $rows;
    }

    /** Applications to donors, and the calls behind them, that wait on GMU (OfficeController::next()). */
    private static function applying(): Collection
    {
        $me = auth()->user();
        $piles = [DonorApplication::GMU => 'panel', DonorApplication::REVIEWING => 'comments', DonorApplication::CHECKING => 'version', DonorApplication::APPROVED => 'letter', DonorApplication::PART_CHECK => 'part'];
        $all = DonorApplication::with(['lead', 'nextLead', 'call.donor', 'people.user', 'files', 'reviews.comments', 'reviews.reviewer', 'request'])->running()->get();
        $row = fn ($pile, $model, $title, $meta, $url, $action, $date, $late) => ['part' => 'donor', 'pile' => $pile, 'model' => $model, 'title' => $title, 'meta' => $meta, 'url' => $url,
            'action' => $action, 'date' => $date, 'late' => $late, 'when' => null];

        return CallTip::with('user')->where('status', 'waiting')->oldest('answer_by')->get()->toBase()
            ->map(fn (CallTip $t) => $row('told', $t, $t->host(), 'From ' . $t->user->name, route('donor.tips.index'), 'Check the call', $t->answer_by, Days::isPast($t->answer_by)))
            ->concat($all->reject(fn (DonorApplication $a) => ($me && $a->involves($me)) || ! OfficeController::waitsOnGmu($a))->toBase()
                ->map(fn (DonorApplication $a) => $row($a->needs_lead_at || $a->lead_unchecked_at ? 'newlead' : $piles[$a->status], $a, $a->name(), $a->reference() . ' · ' . $a->lead->name,
                    route('donor.proposals.show', $a), OfficeController::next($a), $a->due_on, $a->isLate())))
            ->concat(FundingCall::whereNotNull('applications_allowed')->whereNull('leads_to_drcp_at')->whereIn('id', $all->pluck('funding_call_id')->filter())->get()->toBase()
                ->filter(fn (FundingCall $c) => $c->hasTooMany() && ! ($me && $all->where('funding_call_id', $c->id)->contains(fn ($a) => $a->involves($me))))
                ->map(fn (FundingCall $c) => $row('leads', $c, $c->title, $c->reference(), route('donor.calls.applying', $c), 'Bring them together', $c->deadline, false)));
    }

    /** Calls the finder found, for GMU to post or dismiss, while the finder is switched on; closing soonest first. */
    public static function found(): Collection
    {
        if (! config('gmu.call_finder')) {
            return collect();
        }

        return FoundCall::waiting()->get()->sortBy(fn (FoundCall $call) => $call->firstDeadline())->values()->toBase()
            ->map(fn (FoundCall $call) => ['part' => 'donor', 'pile' => 'found', 'model' => $call, 'title' => $call->title, 'meta' => $call->funder,
                'url' => route('found-calls.show', $call), 'action' => 'Check and post', 'date' => $call->firstDeadline(), 'late' => false, 'when' => null]);
    }

    /** Late first, then oldest and nearest first. */
    public static function order(Collection $rows): Collection
    {
        return $rows->sortBy(fn ($row) => [$row['late'] ? 0 : 1, ($row['since'] ?? $row['date'])?->timestamp ?? PHP_INT_MAX])->values();
    }
}
