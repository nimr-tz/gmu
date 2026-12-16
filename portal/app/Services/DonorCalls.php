<?php

namespace App\Services;

use App\Models\FundingCall;
use App\Models\User;
use App\Support\Days;
use Illuminate\Support\Collection;

/**
 * Telling staff about a donor call (the owner, 15 Dec 2026). A call goes to all staff the
 * day it opens: at once when posted open, or on its opening date when that is later. Staff
 * who have not said they are interested are reminded 3, 2 and 1 days before GMU's interest
 * deadline. When an open call changes, everyone is told while interest is open; after the
 * interest deadline, only those who said they are interested.
 */
class DonorCalls
{
    /** The fields whose change staff are told about, in plain words. */
    public const TOLD_FIELDS = [
        'title'             => 'title',
        'description'       => 'description',
        'eligibility'       => 'eligibility',
        'deadline'          => "donor's deadline",
        'interest_deadline' => 'interest deadline',
        'estimated_budget'  => 'budget',
        'call_document'     => 'call document',
        'proposals_allowed' => 'number of proposals NIMR may send',
        'junior_max_years'  => 'junior member rule',
        'required_documents' => 'documents the donor asks for',
    ];

    public const REMINDER_DAYS = [3, 2, 1];

    public function __construct(private Notifier $notifier) {}

    /** Tell staff about the call if it has opened and they have not been told. Returns whether it went out. */
    public function announceIfLive(FundingCall $call): bool
    {
        if (! $call->isLive() || $call->announced_at !== null) {
            return false;
        }

        $call->forceFill(['announced_at' => now()])->saveQuietly();
        $call->loadMissing('donor');

        $this->notifier->tell(
            $this->staff(),
            'new_call',
            'New funding call: ' . $call->title,
            sprintf(
                '%s has a call open%s. %s Read it, and if it fits your work, say whether you would lead it as PI or join a team.',
                $call->donor?->name ?? 'A donor',
                $call->deadline ? ', with the donor\'s deadline on ' . $call->deadline->format('j M Y') : '',
                $call->interest_deadline ? 'GMU takes interest until ' . $call->interest_deadline->format('j M Y') . ' (' . Days::describe($call->interest_deadline) . ').' : ''
            ),
            $call,
            'call',
            'Read the call'
        );

        return true;
    }

    /**
     * An announced call changed: say what changed. While interest is open everyone hears;
     * after the interest deadline only those who said they are interested.
     *
     * @param  array<int, string>  $fields  changed attribute names
     */
    public function changed(FundingCall $call, array $fields): int
    {
        $what = collect($fields)->map(fn ($f) => self::TOLD_FIELDS[$f] ?? null)->filter()->values();
        if ($call->announced_at === null || ! $call->isLive() || $what->isEmpty()) {
            return 0;
        }

        $people = $call->interestOpen()
            ? $this->staff()
            : User::whereIn('id', $call->interests()->pluck('user_id'))->get();

        $extended = in_array('interest_deadline', $fields, true) && $call->interest_deadline;

        return $this->notifier->tell(
            $people,
            'call_changed',
            'A funding call has changed: ' . $call->title,
            sprintf(
                'GMU has changed the %s of "%s".%s Read the call again before you go on.',
                $what->count() > 1 ? $what->slice(0, -1)->implode(', ') . ' and ' . $what->last() : $what->first(),
                $call->title,
                $extended ? ' Interest is now open until ' . $call->interest_deadline->format('j M Y') . '.' : ''
            ),
            $call,
            'call',
            'Read the call'
        );
    }

    /** Remind staff who have not said they are interested, once at each of 3, 2 and 1 days before. Returns how many were told. */
    public function remindIfDue(FundingCall $call): int
    {
        if (! $call->interestOpen() || ! $call->interest_deadline || $call->announced_at === null) {
            return 0;
        }

        $days = Days::until($call->interest_deadline);
        if (! in_array($days, self::REMINDER_DAYS, true) || ($call->interest_reminded_days !== null && $call->interest_reminded_days <= $days)) {
            return 0;
        }

        $call->forceFill(['interest_reminded_days' => $days])->saveQuietly();
        $already = $call->interests()->pluck('user_id');

        return $this->notifier->tell(
            $this->staff()->reject(fn (User $u) => $already->contains($u->id)),
            'call_interest_closing',
            sprintf('Interest closes %s: %s', $days === 1 ? 'tomorrow' : 'in ' . $days . ' days', $call->title),
            sprintf(
                'GMU takes interest in "%s" until the end of %s. If it fits your work, say whether you would lead it as PI or join a team.',
                $call->title,
                $call->interest_deadline->format('j M Y')
            ),
            $call,
            'call',
            'Read the call'
        );
    }

    /** Staff who may say they are interested. */
    private function staff(): Collection
    {
        return User::whereHas('role', fn ($q) => $q->whereIn('name', User::RESEARCH_ROLES))->where('is_active', true)->get();
    }
}
