<?php

namespace App\Services;

use App\Models\FundingCall;
use App\Models\SharedCall;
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
        // A call whose PI was named to GMU is never announced (the owner, 16 Dec 2026).
        if (! $call->isAnnounced() || $call->announced_at !== null) {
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

    // ── Calls staff share (the owner, 16 Dec 2026) ──────────────────────────

    /**
     * A staff member shares a call they found. If GMU already has it (the same link, or the
     * same title), they are told so and nothing new is made. Otherwise GMU is told, and the
     * sharer is thanked. It asks nothing about interest or leading.
     *
     * @return array{0: string, 1: ?FundingCall}  'have' with the call (when they may see it), 'shared', or 'already' when a colleague shared it first
     */
    public function share(User $by, array $data, ?\Illuminate\Http\UploadedFile $document): array
    {
        $link = SharedCall::normalise($data['link']);
        $title = mb_strtolower(trim($data['title']));

        $call = FundingCall::whereNotNull('link')->get(['id', 'link'])->first(fn ($c) => SharedCall::normalise($c->link) === $link)
            ?? FundingCall::whereRaw('LOWER(title) = ?', [$title])->first();
        if ($call) {
            $call = FundingCall::find($call->id);

            return ['have', $by->can('view', $call) ? $call : null];
        }

        $first = SharedCall::where('status', 'new')->get()->first(fn ($c) => SharedCall::normalise($c->link) === $link || mb_strtolower(trim($c->title)) === $title);
        if ($first) {
            return ['already', null];
        }

        $shared = SharedCall::create([
            'shared_by'  => $by->id,
            'link'       => $data['link'],
            'donor_name' => $data['donor_name'],
            'title'      => $data['title'],
            'deadline'   => $data['deadline'],
            'why'        => $data['why'],
            'document'   => $document ? \App\Support\GrantFiles::store($document, 'shared-calls') : null,
        ]);

        $this->notifier->tell(
            $this->notifier->withRole(['coordinator', 'planning_officer']),
            'call_shared',
            $by->name . ' shared a call: ' . $shared->title,
            sprintf('%s found "%s" from %s, with the donor\'s deadline on %s. Why it is worth a look now: "%s" Post it for staff, or say why GMU is not taking it up.',
                $by->name, $shared->title, $shared->donor_name, $shared->deadline->format('j M Y'), $shared->why),
            $shared,
            'gmu',
            'See the shared call'
        );

        return ['shared', null];
    }

    /** GMU posted a call someone shared: they hear it is up, and can say they are interested like everyone. */
    public function postedShared(SharedCall $shared, FundingCall $call, User $by): void
    {
        $shared->update(['status' => 'posted', 'funding_call_id' => $call->id, 'decided_by' => $by->id, 'decided_at' => now()]);
        $call->forceFill(['link' => $call->link ?: $shared->link])->saveQuietly();

        $this->notifier->tell($shared->sharedBy, 'shared_call_posted', 'GMU posted the call you shared',
            sprintf('Thank you for sharing "%s". GMU has posted it%s. If it fits your work, say whether you would lead it as PI or join a team, like everyone else.',
                $call->title, $call->isAnnounced() ? ' for all staff' : ($call->isNamed() ? '' : ', and staff see it on ' . $call->open_date?->format('j M Y'))),
            $call, 'call', 'Read the call');
    }

    /** GMU is not taking a shared call up: the sharer hears why. */
    public function declineShared(SharedCall $shared, string $reason, User $by): void
    {
        if ($shared->status !== 'new') {
            throw new \RuntimeException('GMU has already decided on this call.');
        }
        $shared->update(['status' => 'declined', 'decline_reason' => $reason, 'decided_by' => $by->id, 'decided_at' => now()]);

        $this->notifier->tell($shared->sharedBy, 'shared_call_declined', 'GMU is not taking up the call you shared',
            sprintf('Thank you for sharing "%s". GMU is not taking it up: %s', $shared->title, $reason),
            $shared, 'outcome', 'See your shared calls');
    }

    /** Staff who may say they are interested. */
    private function staff(): Collection
    {
        return User::whereHas('role', fn ($q) => $q->whereIn('name', User::RESEARCH_ROLES))->where('is_active', true)->get();
    }
}
