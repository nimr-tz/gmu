<?php

namespace App\Support;

use App\Models\Seed\SeedApplication;
use App\Support\SeedGrant as S;
use Carbon\CarbonInterface;

/**
 * What an application means to its applicant, in plain words, for the applicant's
 * dashboard (the owner's design): whether it needs them, what they must do by when,
 * where it is on the eight steps, and which date to show beside it.
 *
 * Dates are whole days in East Africa Time: a date is due by the end of that day,
 * and is late only once that day has passed.
 */
class ApplicantView
{
    /** The applicant has something to do on it (not once its submission deadline has passed). */
    public static function needsYou(SeedApplication $a): bool
    {
        return ! $a->submissionClosed()
            && ($a->isRevising() || in_array($a->status, [S::DRAFT, S::SHORTLISTED, S::AGREEMENT_ISSUED], true));
    }

    /**
     * What the applicant must do: [value, date|null, note, short, kind].
     * value: the tile's words ("Revision due 2 Dec"); short: for a sentence ("a revision for …").
     */
    public static function task(SeedApplication $a): ?array
    {
        $call = $a->call;
        $round = $a->latestRound();

        return match (true) {
            $a->submissionClosed() => null,
            $a->isRevising() => ['Revision due', $round?->response_due_at, 'Respond to the reviewers on ' . $a->reference, 'a revision for the ' . $call->title, 'revise'],
            $a->status === S::DRAFT && $call->lateWindowOpen() => ['Concept note due', $call->concept_reopened_until, 'GMU reopened concept notes: submit ' . $a->reference . ' before ' . $call->concept_reopened_until->format('H:i') . ' today', 'a concept note for the ' . $call->title, 'draft'],
            $a->status === S::DRAFT => ['Concept note due', $call->concept_deadline, 'Submit ' . $a->reference . ' before the end of that day', 'a concept note for the ' . $call->title, 'draft'],
            $a->status === S::SHORTLISTED => ['Full proposal due', $call->proposal_deadline, 'With the mentor letter and your CV', 'a full proposal for the ' . $call->title, 'proposal'],
            $a->status === S::AGREEMENT_ISSUED => ['Accept your agreement', null, 'Read it and accept it online', 'your grant agreement for the ' . $call->title, 'agreement'],
            default => null,
        };
    }

    /**
     * While nothing is due from the applicant: who acts next, in a few words, and what happens then.
     * [who, note], so nobody has to ask GMU what is happening.
     */
    public static function waiting(SeedApplication $a): array
    {
        $s = $a->status;

        return match (true) {
            in_array($s, S::CLOSED_STATUSES, true) => ['Nothing more', 'This application is closed. Other open calls are on the Calls page.'],
            $s === S::SUBMITTED          => ['With GMU', 'GMU screens it next: eligibility, completeness and the budget. Nothing is due from you.'],
            $s === S::SCREENED           => ['With GMU', 'GMU picks the two reviewers next. Nothing is due from you.'],
            $s === S::CONCEPT_REVIEW && $a->conceptReviewsDue() => ['With reviewers', 'Two reviewers are marking it. GMU then decides.'],
            $s === S::CONCEPT_REVIEW     => ['With GMU', 'Both reviews are in. GMU tells every applicant the result at the same time.'],
            $s === S::PROPOSAL_SUBMITTED => ['With GMU', 'GMU picks the reviewers next. Nothing is due from you.'],
            $s === S::PROPOSAL_REVIEW    => ['With reviewers', 'GMU decides once the reviews are in.'],
            $s === S::WITH_DRCP          => ['With the DRCP', 'The DRCP decides next, then the Director General.'],
            $s === S::WITH_DG            => ['With the DG', 'The Director General decides next.'],
            $s === S::AWARDED            => ['Awarded', 'The signed agreement is on file.'],
            in_array($s, [S::RECOMMENDED, S::APPROVED, S::AGREEMENT_ACCEPTED], true) => ['With GMU', 'GMU takes the next step and tells you here and by email.'],
            default                      => ['Nothing due', 'Nothing is due from you right now.'],
        };
    }

    /**
     * The one date the applicant's page shows, or, with none to give, who has the application.
     * The countdown runs only while there is time left.
     *
     * @return array{label:string, date:?CarbonInterface, until:?CarbonInterface, value:string, note:string, late:bool}
     */
    public static function next(SeedApplication $a): array
    {
        $call = $a->call;
        $round = $a->latestRound();
        $s = $a->status;
        $open = fn ($date) => $date && ! Days::isPast($date);

        // [label, date, the moment it ends, note, the applicant has to meet it]
        [$label, $date, $until, $note, $mine] = match (true) {
            $a->submissionClosed() => [$a->closedDeadline() ? 'Closed' : 'Now', $a->closedDeadline(), null, 'It can no longer be submitted.', false],
            $a->isRevising() && (bool) $round?->response_due_at => ['Your response is due', $round->response_due_at, $round->response_due_at->copy()->endOfDay(), 'Before the end of that day', true],
            $s === S::DRAFT && $call->lateWindowOpen() => ['Concept notes reopened until', $call->concept_reopened_until, $call->concept_reopened_until, 'Submit before ' . $call->concept_reopened_until->format('H:i') . ' today', true],
            $s === S::DRAFT && $open($call->concept_deadline) => ['Concept notes close', $call->concept_deadline, $call->concept_deadline->copy()->endOfDay(), 'Submit before the end of that day', true],
            $s === S::SHORTLISTED && $open($call->proposal_deadline) => ['Full proposal due', $call->proposal_deadline, $call->proposal_deadline->copy()->endOfDay(), 'Before the end of that day', true],
            $s === S::CONCEPT_REVIEW && (bool) ($due = $a->conceptReviewsDue()) => ['Reviews due', $due, $due, 'By ' . $due->format('H:i') . ' that day', false],
            $s === S::PROPOSAL_REVIEW && (bool) $round?->due_at => ['Reviews due', $round->due_at, $round->due_at->copy()->endOfDay(), 'By the end of that day', false],
            default => ['Now', null, null, '', false],
        };
        if (! $date) {
            return ['label' => $label, 'date' => null, 'until' => null, 'late' => false, 'value' => self::needsYou($a) ? 'With you' : self::waiting($a)[0],
                'note' => $a->submissionClosed() ? 'It can no longer be submitted.' : ''];
        }
        $late = $until !== null && $until->isPast();

        return ['label' => $label, 'date' => $date, 'until' => $late ? null : $until, 'value' => $date->format('j M Y'), 'late' => $late,
            'note' => ! $late ? $note : ($mine ? 'This date has passed. Send it now, or contact GMU.' : 'The reviewers are late. GMU is following up.')];
    }

    /** Whole days from today to the date: negative once it has passed. */
    public static function daysTo(?CarbonInterface $date): ?int
    {
        return $date ? (int) now()->startOfDay()->diffInDays($date->copy()->startOfDay(), false) : null;
    }

    /** "In 10 days", "Today" or "Late"; never "Today" for a date already passed. */
    public static function when(?CarbonInterface $date): ?string
    {
        $d = self::daysTo($date);

        return $d === null ? null : ($d < 0 ? 'Late' : ($d === 0 ? 'Today' : 'In ' . $d . ' ' . ($d === 1 ? 'day' : 'days')));
    }

    /** Where the application sits, for the colours: needs | review | approval | awarded | closed. */
    public static function bucket(SeedApplication $a): string
    {
        return match (true) {
            self::needsYou($a) => 'needs',
            in_array($a->status, S::CLOSED_STATUSES, true), $a->submissionClosed() => 'closed',
            $a->status === S::AWARDED => 'awarded',
            in_array($a->status, [S::RECOMMENDED, S::WITH_DRCP, S::WITH_DG, S::APPROVED, S::AGREEMENT_ACCEPTED], true) => 'approval',
            default => 'review',
        };
    }

    /** The date beside the money on a card: [label, date|null, tone ink class]. */
    public static function cardDate(SeedApplication $a): array
    {
        $round = $a->latestRound();

        return match (true) {
            $a->submissionClosed() => [$a->status === S::SHORTLISTED ? 'Proposal deadline passed' : 'Concept notes closed', $a->closedDeadline(), 'text-danger-ink'],
            $a->isRevising() => ['Response due', $round?->response_due_at, 'text-warn-ink'],
            $a->status === S::DRAFT => ['Concept notes close', $a->call->concept_deadline, 'text-warn-ink'],
            $a->status === S::SHORTLISTED => ['Full proposal due', $a->call->proposal_deadline, 'text-warn-ink'],
            in_array($a->status, [S::CONCEPT_REVIEW, S::PROPOSAL_REVIEW], true) && ($due = $a->conceptReviewsDue() ?? $round?->due_at) => ['Reviews due', $due, 'text-sky-700'],
            $a->status === S::AGREEMENT_ISSUED => ['Agreement issued', $a->agreement_issued_at, 'text-foreground'],
            in_array($a->status, [S::AGREEMENT_ACCEPTED, S::AWARDED], true) => ['Agreement', $a->agreement_accepted_at, 'text-foreground'],
            default => ['Submitted', $a->concept_submitted_at, 'text-foreground'],
        };
    }
}
