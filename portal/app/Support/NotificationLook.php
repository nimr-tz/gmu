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
    /** Icon, and the icon tile's tone classes. */
    public static function icon(string $type): array
    {
        return match ($type) {
            'seed_agreement'                       => ['pen-line', 'bg-warn-soft text-warn-ink'],
            'seed_reminder', 'seed_reviews_late', 'seed_conflict', 'seed_returned', 'seed_reopened' => ['clock', 'bg-warn-soft text-warn-ink'],
            'seed_call', 'new_call', 'call_changed' => ['megaphone', 'bg-blue-50 text-ok-ink'],
            'call_interest_closing'                => ['clock', 'bg-warn-soft text-warn-ink'],
            'proposal_late'                        => ['clock', 'bg-danger-soft text-danger-ink'],
            'proposal_version'                     => ['file-text', 'bg-gray-100 text-gray-700'],
            'seed_approved', 'seed_approval'       => ['check-circle', 'bg-indigo-50 text-indigo-700'],
            'seed_decision', 'seed_screened', 'seed_review', 'seed_reviews_in', 'seed_review_withdrawn' => ['clipboard-check', 'bg-review-soft text-review-ink'],
            'seed_submitted', 'seed_resubmitted'   => ['send', 'bg-gray-100 text-gray-700'],
            // Donor funding proposals (the coordinator hub).
            'proposal_to_clear', 'proposal_cleared' => ['check-circle', 'bg-indigo-50 text-indigo-700'],
            'review_assigned', 'review_in'         => ['clipboard-check', 'bg-review-soft text-review-ink'],
            'review_declined'                      => ['user-plus', 'bg-warn-soft text-warn-ink'],
            'review_late'                          => ['clock', 'bg-danger-soft text-danger-ink'],
            'letter_to_upload'                     => ['upload', 'bg-warn-soft text-warn-ink'],
            'proposal_sent_to_pi'                  => ['send', 'bg-blue-50 text-ok-ink'],
            'call_shared'                          => ['link', 'bg-warn-soft text-warn-ink'],
            'calls_found'                          => ['search', 'bg-warn-soft text-warn-ink'],
            'finder_failed'                        => ['alert-triangle', 'bg-danger-soft text-danger-ink'],
            'found_call_posted'                    => ['megaphone', 'bg-blue-50 text-ok-ink'],
            'shared_call_posted'                   => ['megaphone', 'bg-blue-50 text-ok-ink'],
            'shared_call_declined'                 => ['info', 'bg-gray-100 text-gray-700'],
            'loi_invited'                          => ['check-circle', 'bg-pass-soft text-pass-ink'],
            'loi_not_invited'                      => ['info', 'bg-danger-soft text-danger-ink'],
            'comments_forwarded', 'proposal_returned', 'forward_draft' => ['message-square', 'bg-warn-soft text-warn-ink'],
            'proposal_ready', 'call_interest'      => ['send', 'bg-gray-100 text-gray-700'],
            'selection_result', 'team_added', 'team_changed', 'team_note' => ['user-plus', 'bg-blue-50 text-ok-ink'],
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
     * Who this notice is for, which decides its colour, page and button: 'call' (a call
     * notice to staff), 'applicant' (the PI), 'reviewer', 'gmu', 'approver' or 'other'.
     * A GMU officer GMU assigned as a reviewer hears about that review as a reviewer.
     */
    public static function audience(string $type, User $user, SeedApplication|SeedCall|null $subject): string
    {
        return match (true) {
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
        return match (self::audience($type, $user, $subject)) {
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
        return match (self::audience($type, $user, $subject)) {
            'call'      => $subject->acceptingConceptNotes() ? 'Read and apply' : 'Read the call',
            'applicant' => match (true) {
                $type === 'seed_agreement' && $subject->status === S::AGREEMENT_ISSUED => 'Read the agreement',
                $type === 'seed_decision' && $subject->latestRound()?->decided_at !== null => 'Read their comments',
                in_array($type, ['seed_reminder', 'seed_reopened'], true) && $subject->status === S::DRAFT => 'Finish the concept note',
                $type === 'seed_reminder' && $subject->status === S::SHORTLISTED => 'Finish the full proposal',
                $subject->isEditableByApplicant() => 'Continue the application',
                default => 'Open application',
            },
            'reviewer'  => self::assignment($user, $subject)?->coi_status === 'pending' ? 'Declare interests' : 'Open my reviews',
            'gmu'       => 'Open submission',
            'approver'  => 'Open awaiting decision',
            default     => 'Open',
        };
    }

    /** The page's button words for a stored notification. */
    public static function action(GmuNotification $n, User $user): string
    {
        if (DonorNotice::handles($related = $n->related_type ? $n->related : null)) {
            return DonorNotice::button($related);
        }

        return self::button($n->type, $user, self::subject($n));
    }

    /** Why this person got it, for the email's footer. */
    public static function why(string $type, User $user, SeedApplication|SeedCall|null $subject): string
    {
        return match (self::audience($type, $user, $subject)) {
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
