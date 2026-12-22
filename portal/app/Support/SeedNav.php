<?php

namespace App\Support;

use App\Http\Controllers\SeedGrant\ApprovalsController;
use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Models\Seed\SeedReviewerAssignment;
use App\Models\User;

/**
 * The seed grant entries in the side panel, by role. Reviewing is a role of its own:
 * its entries show only while the person works as a Reviewer (App\Support\RoleSwitch).
 * Each item: [label, url, icon, active route pattern, count or null, count style:
 * false (blue), true (red, an alert) or 'warn' (amber, waiting on this person)].
 */
final class SeedNav
{
    public static function groups(User $user): array
    {
        // The System administrator takes no part in grants: only their account.
        if ($user->isSystemAdmin()) {
            return ['Account' => [
                ['Notifications', route('notifications.index'), 'bell', 'notifications.*', $user->unreadNotificationsCount() ?: null, false],
                ['Profile and settings', route('profile.edit'), 'user', 'profile.*|settings.*', null, false],
            ]];
        }

        // Counts run across every call: GMU, the approvers and applicants may have work in several.
        if ($user->can('manage-seed-grants')) {
            $needs = SeedApplication::where('pi_id', '!=', $user->id)->whereIn('status', [SeedGrant::SUBMITTED, SeedGrant::SCREENED, SeedGrant::PROPOSAL_SUBMITTED, SeedGrant::APPROVED, SeedGrant::AGREEMENT_ACCEPTED])->count();
            $recommended = SeedApplication::where('pi_id', '!=', $user->id)->where('status', SeedGrant::RECOMMENDED)->count();

            $items = [['Calls', route('seed.calls.index'), 'megaphone', 'seed.calls.*|seed.call*', null, false]];
            if (SeedCall::exists()) {
                $items[] = ['Submissions', route('seed.submissions.index'), 'file-text', 'seed.submissions.*', $needs ?: null, false];
                // Sign-off is done on the ranking, so it carries that count; the approvals list is the DRCP's and the DG's.
                $items[] = ['Ranking', route('seed.ranking'), 'list-ordered', 'seed.ranking|seed.shortlist|seed.approvals.*', $recommended ?: null, false];
            }

            return ['Grants' => $items];
        }

        if ($level = ApprovalsController::levelFor($user)) {
            $waiting = SeedApplication::where('pi_id', '!=', $user->id)->where('status', ApprovalsController::QUEUE_STATUS[$level])->count();

            // The owner's Approvals design: Approvals (with what waits, in amber) and Ranking.
            // Their copy of the latest shortlist, once GMU has released one.
            $listed = SeedCall::whereNotNull('shortlist_released_at')->latest('shortlist_released_at')->first();

            return ['Grants' => array_values(array_filter([
                ['Approvals', route('seed.approvals.index'), 'shield-check', 'seed.approvals.*', $waiting ?: null, 'warn'],
                ['Ranking', route('seed.ranking'), 'list-ordered', 'seed.ranking', null, false],
                $listed ? ['Shortlist', route('seed.shortlist', $listed), 'file-text', 'seed.shortlist', null, false] : null,
            ]))];
        }

        // Staff (the owner's "Staff Pages" design): their calls, then their account. Their
        // applications and agreements are on the dashboard, which opens each one.
        $items = [];
        if (SeedCall::where('status', '!=', 'draft')->exists()) {
            $items[] = ['Calls', route('seed.calls.index'), 'megaphone', 'seed.calls.*|seed.call', null, false];
        }
        $unread = $user->unreadNotificationsCount();

        return ($items ? ['My grants' => $items] : []) + ['Account' => [
            ['Notifications', route('notifications.index'), 'bell', 'notifications.*', $unread ?: null, false],
            ['Profile and settings', route('profile.edit'), 'user', 'profile.*|settings.*', null, false],
        ]];
    }

    /**
     * The Reviewer's panel (components/reviewer-panel): how far they have come, and the few
     * figures that help them review (the owner, 21 Dec 2026: only if the figure is useful).
     *   left   reviews still to do: every answer marked but not submitted, part marked, not started
     *   marks  their own marks on the call's concept notes, to stay consistent: how many notes, the
     *          mean total, the lowest and highest, and the mean by criterion [name, mean, max].
     *          Null before two are submitted: one note is no average.
     *
     * @return array{todo: list<int>, done: list<int>, left: array<string, int>, marks: ?array}
     */
    public static function reviews(User $user): array
    {
        [$todo, $done] = self::assignments($user);

        $left = $todo->countBy(fn ($a) => self::progress($a));

        // Their latest submitted review of each concept note, in the call they last reviewed for. A note
        // back with them after a revision is still to do, so its earlier mark no longer counts.
        $given = $done->where('stage', 'concept')
            ->map(fn ($a) => ['call' => $a->application->call, 'review' => $a->application->stageRounds('concept')->map(fn ($r) => $a->submittedIn($r))->filter()->last()])
            ->filter(fn ($g) => $g['review']?->total !== null)
            ->sortByDesc(fn ($g) => $g['review']->submitted_at);
        $call = $given->first()['call'] ?? null;
        $reviews = $call ? $given->filter(fn ($g) => $g['call']->id === $call->id)->pluck('review') : collect();
        $marks = $reviews->count() < 2 ? null : [
            'count'    => $reviews->count(),
            'mean'     => round($reviews->avg('total'), 1),
            'low'      => $reviews->min('total'),
            'high'     => $reviews->max('total'),
            'max'      => $call->form()->maxTotal('concept'),
            'criteria' => array_map(fn ($c, $key) => [$key, $c[0], round($reviews->avg(fn ($r) => $r->score($key) ?? 0), 1), $c[2]],
                $call->form()->criteria('concept'), array_keys($call->form()->criteria('concept'))),
        ];

        return ['todo' => $todo->pluck('id')->all(), 'done' => $done->pluck('id')->all(), 'left' => $left->all(), 'marks' => $marks];
    }

    /** How far a review still to do has come: every answer marked but not submitted, started, or new. */
    public static function progress(SeedReviewerAssignment $assignment): string
    {
        $draft = $assignment->application->openRound($assignment->stage)?->reviews->firstWhere('seed_reviewer_assignment_id', $assignment->id);
        $asked = $assignment->stage === 'concept' ? count($assignment->application->call->form()->conceptQuestions()) : 0;
        $marked = count(array_filter($draft?->question_scores ?? [], fn ($m) => $m !== null));

        return match (true) {
            $asked > 0 && $marked >= $asked => 'marked',
            $draft !== null                 => 'started',
            default                         => 'new',
        };
    }

    /** How many reviews wait on this person. */
    public static function reviewsWaiting(User $user): int
    {
        return self::assignments($user)[0]->count();
    }

    /** This person's reviews: [those waiting on them, the rest]. */
    private static function assignments(User $user): array
    {
        $controller = app(\App\Http\Controllers\SeedGrant\ReviewsController::class);

        return SeedReviewerAssignment::with(['application.rounds.reviews', 'application.call'])
            ->where('reviewer_id', $user->id)->whereNull('removed_at')->get()
            ->partition(fn ($a) => $controller->needsAction($a))->all();
    }
}
