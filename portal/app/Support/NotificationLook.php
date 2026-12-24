<?php

namespace App\Support;

use App\Models\GmuNotification;
use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Models\Seed\SeedReviewerAssignment;
use App\Models\User;
use App\Support\SeedGrant as S;

/**
 * How a notification shows on the Notifications page and in its email, from the owner's
 * "Staff Pages" and "Email" designs: who it is for, its icon, the reference it is about,
 * the page it opens and what the button says. One place, so the page and the email agree.
 */
class NotificationLook
{
    /** The call finder's notices: about a search, not an application or a call. */
    private const FINDER = ['calls_found', 'finder_failed'];

    /** Icon, and the icon tile's tone classes. */
    public static function icon(string $type): array
    {
        if (DonorNotice::is($type)) {
            return DonorNotice::icon($type);
        }

        return match ($type) {
            'seed_agreement'                       => ['pen-line', 'bg-warn-soft text-warn-ink'],
            'seed_reminder', 'seed_reviews_late', 'seed_conflict', 'seed_returned', 'seed_reopened' => ['clock', 'bg-warn-soft text-warn-ink'],
            'seed_shortlist'                       => ['list-ordered', 'bg-indigo-50 text-indigo-700'],
            'seed_call', 'new_call'                => ['megaphone', 'bg-blue-50 text-ok-ink'],
            'seed_approved', 'seed_approval'       => ['check-circle', 'bg-indigo-50 text-indigo-700'],
            'seed_decision', 'seed_screened', 'seed_review', 'seed_reviews_in', 'seed_review_withdrawn' => ['clipboard-check', 'bg-review-soft text-review-ink'],
            'seed_submitted', 'seed_resubmitted'   => ['send', 'bg-gray-100 text-gray-700'],
            'gmu_message'                          => ['mail', 'bg-blue-50 text-ok-ink'],
            'calls_found'                          => ['search', 'bg-warn-soft text-warn-ink'],
            'finder_failed'                        => ['alert-triangle', 'bg-danger-soft text-danger-ink'],
            default                                => ['bell', 'bg-gray-100 text-gray-700'],
        };
    }

    /** The application or call it is about, for its reference chip. */
    public static function subject(GmuNotification $n): SeedApplication|SeedCall|null
    {
        $related = $n->related_type ? $n->related : null;

        return $related instanceof SeedApplication || $related instanceof SeedCall ? $related : null;
    }

    /**
     * Who this notice is for, which decides its colour, page and button: 'copy' (the shortlist,
     * for the DRCP and the DG to know), 'call' (a call notice to staff), 'applicant' (the PI), 'reviewer', 'gmu', 'approver' or 'other'.
     * A GMU officer GMU assigned as a reviewer hears about that review as a reviewer.
     */
    public static function audience(string $type, User $user, SeedApplication|SeedCall|null $subject): string
    {
        return match (true) {
            $type === 'seed_shortlist'                         => 'copy',
            $subject instanceof SeedCall                       => 'call',
            ! $subject instanceof SeedApplication              => 'other',
            $user->id === $subject->pi_id                      => 'applicant',
            $type === 'seed_review', $type === 'seed_review_withdrawn',
            $type === 'seed_reminder' && self::assignment($user, $subject) !== null => 'reviewer',
            $user->can('manage-seed-grants')                   => 'gmu',
            $user->can('approve-seed-grants')                  => 'approver',
            default                                            => 'other',
        };
    }

    /** The page the notice opens: the same for the page's button and the email's. */
    public static function url(string $type, User $user, SeedApplication|SeedCall|null $subject): ?string
    {
        if (in_array($type, self::FINDER, true)) {
            return route('dashboard', ['pile' => 'found']);
        }

        return match (self::audience($type, $user, $subject)) {
            'copy'      => $subject ? route('seed.shortlist', $subject) : null,
            'call'      => route('seed.calls.show', $subject),
            'applicant' => $type === 'seed_agreement' && $subject->status === S::AGREEMENT_ISSUED
                ? route('seed.applications.agreement', $subject)
                : route('seed.applications.show', $subject),
            'reviewer'  => ($assignment = self::assignment($user, $subject))
                ? route('seed.reviews.show', $assignment)
                : route('seed.reviews.index'),
            'gmu'       => $subject->gmuUrl(),
            'approver'  => route('seed.approvals.show', $subject),
            default     => $subject instanceof SeedApplication ? route('dashboard') : null,
        };
    }

    /** What the button says: the page it opens, in the reader's words. */
    public static function button(string $type, User $user, SeedApplication|SeedCall|null $subject): string
    {
        if (in_array($type, self::FINDER, true)) {
            return 'Open the dashboard';
        }

        return match (self::audience($type, $user, $subject)) {
            'copy'      => 'See the shortlist',
            'call'      => $subject->acceptingConceptNotes() ? 'Read and apply' : 'Read the call',
            'applicant' => match (true) {
                $type === 'seed_agreement' && $subject->status === S::AGREEMENT_ISSUED => 'Read the agreement',
                $type === 'seed_decision' && $subject->status === S::SHORTLISTED => ResultLetter::hasComments($subject) ? 'Read the comments and start' : 'Start your full proposal',
                $type === 'seed_decision' && $subject->status === S::CONCEPT_DECLINED => ResultLetter::hasComments($subject) ? 'Read the comments' : 'Open your application',
                $type === 'seed_decision' && $subject->latestRound()?->decided_at !== null => 'Read their comments',
                in_array($type, ['seed_reminder', 'seed_reopened'], true) && $subject->status === S::DRAFT => 'Finish the concept note',
                $type === 'seed_reminder' && $subject->status === S::SHORTLISTED => 'Finish the full proposal',
                $subject->isEditableByApplicant() => 'Continue the application',
                default => 'Open application',
            },
            'reviewer'  => self::assignment($user, $subject)?->coi_status === 'pending' ? 'Declare interests' : 'Open my reviews',
            'gmu'       => $type === 'seed_conflict' && $subject instanceof SeedApplication && $subject->leftPlaces()->isNotEmpty() ? 'Pick a new reviewer' : 'Open submission',
            'approver'  => 'Open awaiting decision',
            default     => 'Open',
        };
    }

    /** The page's button words for a stored notification. */
    public static function action(GmuNotification $n, User $user): string
    {
        if (DonorNotice::is($n->type)) {
            return DonorNotice::button($n->type);
        }

        return $n->type === 'gmu_message' ? ($n->related?->button_label ?? 'Open') : self::button($n->type, $user, self::subject($n));
    }

    /** Why this person got it, for the email's footer. */
    public static function why(string $type, User $user, SeedApplication|SeedCall|null $subject): string
    {
        if (in_array($type, self::FINDER, true)) {
            return 'You are receiving this as GMU: found calls wait for GMU to check.';
        }

        return match (self::audience($type, $user, $subject)) {
            'copy'      => 'You are receiving this copy as ' . ($user->hasRole('dg') ? 'the Director General' : 'the DRCP') . '.',
            'call'      => 'You are receiving this as NIMR staff.',
            'applicant' => 'You are receiving this as the PI on ' . $subject->reference . '.',
            'reviewer'  => 'You are receiving this because GMU assigned you as a reviewer.',
            'gmu'       => 'You are receiving this as GMU staff running the call.',
            'approver'  => $user->hasRole('dg') ? 'You are receiving this as the Director General.' : 'You are receiving this as the DRCP.',
            default     => 'You are receiving this because you take part in this grant.',
        };
    }

    /**
     * The applicant's next deadline, for a reminder email's key facts: the call's closing
     * day for a draft, the full proposal's for a shortlisted one, the response day for a
     * revision.
     */
    public static function deadline(SeedApplication $application): ?string
    {
        // Reopened for latecomers: the late window's end is the deadline now.
        if ($application->status === S::DRAFT && $application->call?->lateWindowOpen()) {
            return $application->call->concept_reopened_until->format('j M Y H:i') . ' EAT';
        }

        $due = match (true) {
            $application->status === S::DRAFT       => $application->call?->concept_deadline,
            $application->status === S::SHORTLISTED => $application->call?->proposal_deadline,
            $application->isRevising()              => $application->roundAwaitingResponse()?->response_due_at,
            default                                 => null,
        };

        return $due ? $due->format('j M Y') . ', end of day EAT' : null;
    }

    /** The person's current place on this application's review panel, if they have one. */
    private static function assignment(User $user, SeedApplication $application): ?SeedReviewerAssignment
    {
        return $application->assignments()->where('reviewer_id', $user->id)->whereNull('removed_at')->latest('id')->first();
    }
}
