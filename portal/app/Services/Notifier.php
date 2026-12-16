<?php

namespace App\Services;

use App\Mail\SeedGrantNotice;
use App\Models\Award;
use App\Models\CallInterest;
use App\Models\ComplianceCalendar;
use App\Models\EthicsRenewal;
use App\Models\FundingCall;
use App\Models\GmuNotification;
use App\Models\Proposal;
use App\Models\Report;
use App\Models\User;
use App\Support\Days;
use App\Support\DonorNotice;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * In-app notifications (audit finding M4).
 *
 * The notifications table, the bell in the topbar, the unread badge and the
 * notifications page all existed — and nothing in the system ever created a
 * record, so the "internal workflow notifications" promised in the GMU concept
 * were silently never delivered. Every event that a person needs to act on
 * goes through here.
 */
class Notifier
{
    /**
     * @param  User|Collection<int, User>|iterable<User>  $recipients
     */
    public function send(mixed $recipients, string $type, string $title, string $message, ?Model $related = null): int
    {
        $recipients = $recipients instanceof User ? [$recipients] : $recipients;
        $sent = 0;

        foreach ($recipients as $user) {
            if (! $user instanceof User || ! $user->is_active) {
                continue;
            }

            GmuNotification::create([
                'user_id'      => $user->id,
                'type'         => $type,
                'title'        => $title,
                'message'      => $message,
                'related_type' => $related ? $related::class : null,
                'related_id'   => $related?->getKey(),
            ]);

            $sent++;
        }

        return $sent;
    }

    /**
     * Donor funding: tell people in the portal and by email (the owner, 14 Dec 2026). The
     * email carries the same headline and message, the key facts and one button to the
     * page. $kind picks the email's band (SeedGrantNotice::KINDS). The person who did the
     * step is never told about it.
     */
    public function tell(mixed $recipients, string $type, string $title, string $message, ?Model $related = null, string $kind = 'update', ?string $button = null): int
    {
        $actor = auth()->id();
        $people = collect($recipients instanceof User ? [$recipients] : $recipients)
            ->filter(fn ($u) => $u instanceof User && $u->is_active && $u->id !== $actor)
            ->unique('id')->values();

        $sent = $this->send($people, $type, $title, $message, $related);
        $this->email($people, $title, $message, $related, $kind, $button);

        return $sent;
    }

    /**
     * On a web request the emails go once the page has been sent back, so the person who
     * clicked doesn't wait on the mail server; commands and tests send them at once. A
     * failure is logged and never undoes the step.
     */
    private function email(iterable $people, string $title, string $message, ?Model $related, string $kind, ?string $button): void
    {
        $style = SeedGrantNotice::KINDS[$kind] ?? SeedGrantNotice::KINDS['update'];
        $mails = [];

        foreach ($people as $user) {
            if (! filled($user->email)) {
                continue;
            }
            $mails[] = [$user, new SeedGrantNotice(
                recipientName: $user->name,
                headline: $title,
                body: $message,
                actionUrl: DonorNotice::url($related) ?? route('notifications.index'),
                reference: DonorNotice::reference($related),
                button: $button ?? DonorNotice::button($related),
                style: $style,
                facts: DonorNotice::facts($related),
                why: DonorNotice::why($user, $related),
            )];
        }

        if (! $mails) {
            return;
        }

        $send = function () use ($mails, $title) {
            foreach ($mails as [$user, $mail]) {
                try {
                    Mail::to($user->email)->send($mail);
                } catch (Throwable $e) {
                    Log::warning('Donor funding email not sent', ['title' => $title, 'user_id' => $user->id, 'reason' => $e->getMessage()]);
                }
            }
        };

        app()->runningInConsole() ? $send() : app()->terminating($send);
    }

    /** The GMU coordinator: every proposal passes through her, so she hears of every step. */
    public function coordinators(): Collection
    {
        return User::whereHas('role', fn ($q) => $q->where('name', 'coordinator'))->where('is_active', true)->get();
    }

    /** Everyone with one of these roles. */
    public function withRole(string|array $roles): Collection
    {
        return User::whereHas('role', fn ($q) => $q->whereIn('name', (array) $roles))->where('is_active', true)->get();
    }

    // ── Pre-award ───────────────────────────────────────────────────────────

    /** A new call is open: tell the researchers who could apply. */
    public function callPosted(FundingCall $call): int
    {
        return $this->tell(
            $this->researchers(),
            'new_call',
            'New funding call: ' . $call->title,
            sprintf(
                '%s has opened a call closing %s (%s). Express your interest through the portal if you intend to apply.',
                $call->donor?->name ?? 'A donor',
                $call->deadline?->format('j M Y'),
                Days::describe($call->deadline)
            ),
            $call,
            'call',
            'Read the call'
        );
    }

    /**
     * The coordinator selected this person to lead a proposal. Those not selected hear
     * nothing: they stay available, and the PI may still bring them onto a team.
     */
    public function selectedToLead(CallInterest $interest, Proposal $proposal): int
    {
        $call = $interest->fundingCall;

        return $this->tell(
            $interest->user,
            'selection_result',
            'You have been selected to lead a proposal',
            sprintf(
                'GMU has selected you to lead NIMR\'s proposal to %s for "%s". Your proposal is open in the portal: choose your team, upload the first version, then send it to GMU for review.%s',
                $call?->donor?->name ?? 'the donor',
                $call?->title,
                $interest->gmu_notes ? ' A note from GMU: ' . $interest->gmu_notes : ''
            ),
            $proposal,
            'action',
            'Open your proposal'
        );
    }

    /** A review track is waiting on someone. */
    /** The coordinator named someone for a review track: what to read, by when, and where it goes. */
    public function reviewRequested(Proposal $proposal, User $reviewer, \App\Models\ProposalReview $review): int
    {
        return $this->tell(
            $reviewer,
            'review_assigned',
            $review->trackName() . ' requested: ' . $proposal->reference(),
            sprintf(
                'The GMU coordinator has named you for the %s of "%s" (round %d), due by the end of %s. Read the latest versions and say whether you support it. Your comments go to the coordinator, who passes them to the team without your name. If you can\'t review it, say so on the page so she can name someone else.',
                strtolower($review->trackName()), $proposal->title, max(1, (int) $proposal->review_round), $review->due_on?->format('j M Y') ?? 'this week'
            ),
            $proposal,
            'review',
            'Open your review'
        );
    }

    /** Where a proposal has got to, for the people on it. */
    public function proposalStatusChanged(Proposal $proposal, string $from, string $to): int
    {
        $readable = str_replace('_', ' ', $to);

        return $this->tell(
            collect(array_filter([$proposal->leadPi, $proposal->assignedOfficer]))->concat($this->coordinators()),
            'proposal_status',
            'Proposal moved to ' . $readable,
            sprintf('"%s" moved from %s to %s.', $proposal->title, str_replace('_', ' ', $from), $readable),
            $proposal
        );
    }

    // ── Award and post-award ────────────────────────────────────────────────

    public function awardCreated(Award $award): int
    {
        $recipients = array_filter([
            $award->proposal?->leadPi,
            $award->proposal?->assignedOfficer,
        ]);

        return $this->tell(
            $recipients,
            'award_created',
            'Award recorded: ' . $award->contract_number,
            sprintf(
                '"%s" runs from %s to %s. Reporting deadlines have been added to the compliance calendar.',
                $award->title,
                $award->start_date?->format('j M Y'),
                $award->end_date?->format('j M Y')
            ),
            $award
        );
    }

    public function reportDue(Report $report, int $daysAhead): int
    {
        $lead = $report->award?->proposal?->leadPi;

        if (! $lead) {
            return 0;
        }

        return $this->send(
            $lead,
            'report_due',
            ucfirst($report->report_type) . ' report due in ' . $daysAhead . ' days',
            sprintf('"%s" for %s is due on %s.', $report->title, $report->award?->title, $report->due_date?->format('j M Y')),
            $report
        );
    }

    /** The GMU has ruled on a submitted report. */
    public function reportDecision(Report $report): int
    {
        $recipients = array_filter([$report->submittedBy, $report->award?->proposal?->leadPi]);

        return $this->tell(
            $recipients,
            'report_decision',
            'Report ' . $report->status . ': ' . $report->title,
            $report->status === 'approved'
                ? sprintf('"%s" has been verified and is cleared for submission to the donor.', $report->title)
                : sprintf('"%s" was returned. %s', $report->title, $report->gmu_comments ?: 'See the GMU comments on the report.'),
            $report
        );
    }

    public function complianceDue(ComplianceCalendar $item, int $daysAhead): int
    {
        $lead = $item->award?->proposal?->leadPi;

        if (! $lead) {
            return 0;
        }

        return $this->send(
            $lead,
            'compliance_due',
            'Deliverable due in ' . $daysAhead . ' days',
            sprintf('"%s" (%s) for %s is due on %s.', $item->title, $item->deliverable_type, $item->award?->title, $item->due_date?->format('j M Y')),
            $item
        );
    }

    public function ethicsExpiring(EthicsRenewal $renewal, int $daysAhead): int
    {
        $lead = $renewal->award?->proposal?->leadPi;

        if (! $lead) {
            return 0;
        }

        return $this->send(
            $lead,
            'ethics_renewal',
            'Ethics approval expires in ' . $daysAhead . ' days',
            sprintf('Protocol %s for %s expires on %s. Start the renewal now to avoid a lapse.', $renewal->ethics_number, $renewal->award?->title, $renewal->expiry_date?->format('j M Y')),
            $renewal
        );
    }

    /** Everyone in the GMU office, for things the unit must act on. */
    public function gmuOffice(string $type, string $title, string $message, ?Model $related = null): int
    {
        return $this->tell(
            User::whereHas('role', fn($q) => $q->whereIn('name', ['coordinator', 'planning_officer']))
                ->where('is_active', true)->get(),
            $type,
            $title,
            $message,
            $related,
            'gmu'
        );
    }

    private function researchers(): Collection
    {
        return User::whereHas('role', fn($q) => $q->whereIn('name', User::RESEARCH_ROLES))
            ->where('is_active', true)
            ->get();
    }
}
