<?php

namespace App\Console\Commands;

use App\Mail\WeeklyDigestMail;
use App\Models\Award;
use App\Models\CallInterest;
use App\Models\ComplianceCalendar;
use App\Models\EthicsRenewal;
use App\Models\FundingCall;
use App\Models\Proposal;
use App\Models\Report;
use App\Models\Seed\SeedCall;
use App\Models\User;
use App\Services\SeedGrant\Workflow;
use App\Support\Days;
use App\Support\DonorLook;
use App\Support\GmuWaiting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * The Monday digest to GMU (coordinators and planning officers), across the seed
 * grant and donor funding. "Waiting on GMU" is the same list as the home page.
 */
class SendWeeklyDigest extends Command
{
    protected $signature   = 'gmu:send-weekly-digest';
    protected $description = 'Send the weekly digest email to GMU coordinators and planning officers.';

    public function handle(Workflow $workflow): int
    {
        $recipients = User::whereHas('role', fn ($q) => $q->whereIn('name', ['coordinator', 'planning_officer']))
            ->where('is_active', true)
            ->get();

        if ($recipients->isEmpty()) {
            $this->warn('No active coordinators or planning officers found.');

            return Command::SUCCESS;
        }

        $waiting = GmuWaiting::seed($workflow)->concat(GmuWaiting::donor())->count();
        $overdue = $this->overdue();
        $upcoming = $this->upcoming();
        $interest = $this->interest();
        $attention = $this->attention();
        $thisWeek = $this->thisWeek();

        foreach ($recipients as $user) {
            try {
                Mail::to($user->email)->send(new WeeklyDigestMail($user->name, $waiting, $overdue, $upcoming, $interest, $attention, $thisWeek));
            } catch (\Throwable $e) {
                $this->warn("  digest to {$user->email} failed: {$e->getMessage()}");
                Log::error('Weekly digest failed', ['recipient' => $user->email, 'error' => $e->getMessage()]);
            }
        }

        $this->info("Weekly digest sent to {$recipients->count()} recipient(s).");

        return Command::SUCCESS;
    }

    /** Reports, deliverables and ethics approvals past their date, oldest first. */
    private function overdue(): array
    {
        $rows = collect();

        Report::with('award')->where('status', 'pending')->whereNotNull('due_date')->get()
            ->filter(fn ($r) => Days::isPast($r->due_date))
            ->each(fn ($r) => $rows->push(['label' => $r->title, 'ref' => $r->award?->reference(), 'since' => $r->due_date]));

        ComplianceCalendar::with('award')->whereIn('status', ['upcoming', 'overdue'])->get()
            ->filter(fn ($c) => Days::isPast($c->due_date))
            ->each(fn ($c) => $rows->push(['label' => $c->title, 'ref' => $c->award?->reference(), 'since' => $c->due_date]));

        EthicsRenewal::with('award')->whereNotIn('renewal_status', ['renewed'])->get()
            ->filter(fn ($e) => Days::isPast($e->expiry_date))
            ->each(fn ($e) => $rows->push(['label' => 'Ethics approval ' . $e->ethics_number, 'ref' => $e->award?->reference(), 'since' => $e->expiry_date]));

        return $rows->sortBy(fn ($row) => $row['since']->timestamp)->values()->all();
    }

    /** Everything falling due in the next 14 days, from both parts, nearest first. */
    private function upcoming(): array
    {
        $rows = collect();
        $soon = fn ($date) => $date && ! Days::isPast($date) && Days::until($date) <= 14;

        Report::with('award')->whereIn('status', ['pending', 'rejected'])->get()->filter(fn ($r) => $soon($r->due_date))
            ->each(fn ($r) => $rows->push(['label' => $r->title, 'ref' => $r->award?->reference(), 'due' => $r->due_date]));
        ComplianceCalendar::with('award')->where('status', 'upcoming')->get()->filter(fn ($c) => $soon($c->due_date))
            ->each(fn ($c) => $rows->push(['label' => $c->title, 'ref' => $c->award?->reference(), 'due' => $c->due_date]));
        EthicsRenewal::with('award')->whereNotIn('renewal_status', ['renewed', 'expired'])->get()->filter(fn ($e) => $soon($e->expiry_date))
            ->each(fn ($e) => $rows->push(['label' => 'Ethics approval ' . $e->ethics_number . ' expires', 'ref' => $e->award?->reference(), 'due' => $e->expiry_date]));
        FundingCall::with('donor')->where('status', 'open')->get()->filter(fn ($c) => $soon($c->deadline))
            ->each(fn ($c) => $rows->push(['label' => trim(($c->donor?->acronym ?: $c->donor?->name) . ' ' . $c->title) . ' call closes', 'ref' => null, 'due' => $c->deadline]));
        SeedCall::where('status', 'open')->get()->filter(fn ($c) => $soon($c->concept_deadline))
            ->each(fn ($c) => $rows->push(['label' => 'Seed grant concept notes close', 'ref' => $c->title, 'due' => $c->concept_deadline]));

        return $rows->sortBy(fn ($row) => $row['due']->timestamp)->values()->all();
    }

    /** Calls that drew new interest from staff this week. */
    private function interest(): array
    {
        $week = CallInterest::where('created_at', '>=', now()->subWeek())->pluck('funding_call_id')->countBy();

        return FundingCall::whereIn('id', $week->keys())->withCount('interests')->get()
            ->map(fn ($call) => ['title' => $call->title, 'week' => $week[$call->id], 'all' => $call->interests_count])
            ->sortByDesc('week')->values()->all();
    }

    /** Active awards off track, at risk or ended without a closeout. */
    private function attention(): array
    {
        $order = ['offtrack' => 0, 'closeout' => 1, 'atrisk' => 2];

        return Award::withHealth()->with('closeout')->where('status', 'active')->get()
            ->map(function (Award $award) {
                [$key, $label] = DonorLook::awardHealth($award);
                if (! in_array($key, ['offtrack', 'atrisk', 'closeout'], true)) {
                    return null;
                }

                return [
                    'key'   => $key,
                    'title' => $award->title,
                    'state' => $key === 'closeout' ? 'ended' : strtolower($label),
                    'note'  => $key === 'closeout'
                        ? ($award->closeout ? 'closeout under way' : 'closeout not started')
                        : round($award->burnRate()) . '% spent, ' . DonorLook::timeUsed($award) . '% of time',
                ];
            })
            ->filter()
            ->sortBy(fn ($row) => $order[$row['key']])
            ->values()->all();
    }

    /** What was new in the last seven days (slide 15 of the GMU concept). */
    private function thisWeek(): array
    {
        $since = now()->subWeek();

        return [
            'new_calls' => FundingCall::with('donor')->where('created_at', '>=', $since)->orderBy('deadline')->get()
                ->map(fn ($c) => ['title' => $c->title, 'note' => collect([$c->donor?->acronym ?: $c->donor?->name, $c->deadline ? 'closes ' . DonorLook::date($c->deadline) : null])->filter()->implode(' · ')])->all(),
            'submissions' => Proposal::with('fundingCall.donor', 'leadPi')->whereNotNull('submitted_at')->where('submitted_at', '>=', $since)->get()
                ->map(fn ($p) => ['title' => $p->title, 'note' => collect([$p->leadPi?->name, $p->fundingCall?->donor?->acronym])->filter()->implode(' · ')])->all(),
            'new_awards' => Award::with('donor')->where('created_at', '>=', $since)->get()
                ->map(fn ($a) => ['title' => $a->title, 'note' => DonorLook::money($a->total_budget, $a->currency)])->all(),
        ];
    }
}
