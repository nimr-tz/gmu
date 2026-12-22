<?php

namespace App\Support;

use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Models\User;
use App\Services\SeedGrant\Workflow;
use App\Support\SeedGrant as S;
use Illuminate\Support\Collection;

/**
 * Where a call's shortlist stands: what GMU has chosen and holds, what is still open, and whether
 * the results can go out. GMU's choices are held until GMU releases them to every applicant at
 * once (the owner, 22 Dec 2026); Workflow::releaseShortlist does that. GMU only has to pick the
 * notes to shortlist: the other reviewed ones go out as not shortlisted.
 */
final class Shortlist
{
    /** @param  Collection<int, SeedApplication>  $applications  the call's */
    private function __construct(
        public readonly SeedCall $call,
        public readonly Collection $in,          // held: to be shortlisted
        public readonly Collection $out,         // held: not to be shortlisted
        public readonly Collection $rest,        // reviewed and not picked: not shortlisted, on release
        public readonly Collection $open,        // not reviewed in full: screening, or with its reviewers
        public readonly Collection $correcting,  // sent back to the applicant, who has not returned it
        public readonly Collection $through,     // already told they are shortlisted, whatever came after
        public readonly Collection $declined,    // already told they are not
    ) {}

    public static function of(SeedCall $call, ?Collection $applications = null): self
    {
        $all = $applications?->where('seed_call_id', $call->id) ?? $call->applications()->with(['pi', 'rounds.reviews', 'assignments'])->orderBy('reference')->get();
        $all->each(fn (SeedApplication $a) => $a->setRelation('call', $call));
        $undecided = $all->filter(fn (SeedApplication $a) => in_array($a->status, [S::SUBMITTED, S::SCREENED, S::CONCEPT_REVIEW], true) && $a->heldResult() === null);
        [$rest, $open] = $undecided->partition(fn (SeedApplication $a) => self::reviewed($a));
        $held = fn (string $choice) => $all->filter(fn (SeedApplication $a) => $a->heldResult() === $choice)->values();

        return new self($call, $held('advance'), $held('decline'),
            $rest->values(), $open->values(),
            $all->filter(fn (SeedApplication $a) => $a->isReturned() || $a->status === S::CONCEPT_REVISION)->values(),
            $all->reject(fn (SeedApplication $a) => in_array($a->status, S::CONCEPT_STATUSES, true))->values(),
            $all->where('status', S::CONCEPT_DECLINED)->values());
    }

    /** Both reviewers have sent their marks. */
    private static function reviewed(SeedApplication $a): bool
    {
        $round = $a->openRound('concept');
        $slots = $a->activeAssignments('concept')->whereIn('label', Workflow::SLOTS);

        return $round && $slots->count() === count(Workflow::SLOTS) && $slots->every(fn ($slot) => $slot->submittedIn($round) !== null);
    }

    /** Everyone told "not shortlisted" on the next release: those GMU said no to, and those it did not pick. */
    public function declining(): Collection
    {
        return $this->out->concat($this->rest);
    }

    /** Everyone who hears on the next release. */
    public function held(): Collection
    {
        return $this->in->concat($this->declining());
    }

    /** @return array{0: int, 1: int}  how many are shortlisted, of all those reviewed, whenever they are told */
    public function counts(): array
    {
        $in = $this->in->count() + $this->through->count();

        return [$in, $in + $this->declining()->count() + $this->declined->count()];
    }

    /** Why the results cannot go out yet, in a sentence; null when they can. */
    public function blocked(): ?string
    {
        $open = $this->open->count();

        return match (true) {
            $this->call->acceptingConceptNotes() => 'Concept notes are still coming in' . ($this->call->conceptClosesAt() ? ', until ' . $this->call->conceptClosesAt()->format($this->call->lateWindowOpen() ? 'j M Y H:i' : 'j M Y') : '') . '. Release the results after that.',
            $open > 0 => $open . ' concept ' . str('note')->plural($open) . ' ' . ($open === 1 ? 'is' : 'are') . ' not fully reviewed yet. Everyone is told at the same time.',
            // Nobody picked looks the same as not started, so a call with no shortlist has to be said note by note.
            $this->in->isEmpty() && $this->rest->isNotEmpty() => 'Nobody is shortlisted yet. Pick the notes to shortlist; the rest go out as not shortlisted.',
            $this->held()->isEmpty() => 'No concept note is waiting for its result.',
            default => null,
        };
    }

    public function ready(): bool
    {
        return $this->blocked() === null;
    }

    /** Whether this person's own note is among those not told yet: someone else then releases the results. */
    public function hasOwnOf(User $user): bool
    {
        return $this->held()->concat($this->open)->concat($this->correcting)->contains('pi_id', $user->id);
    }
}
