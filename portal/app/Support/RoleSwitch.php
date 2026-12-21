<?php

namespace App\Support;

use App\Models\Proposal;
use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedReviewerAssignment;
use App\Models\User;

/**
 * The role a person is working in, for those with more than one (owner, 21 Dec 2026):
 * their own role, and Reviewer. The side panel shows only that role's pages, with the
 * switcher (components/role-switch) at its top.
 *
 * It follows the page: any review page is Reviewer, and any other page is the person's own
 * role, so a link from an email always opens with the right panel. Pages both roles share
 * (notifications, the profile) keep the role they were opened from. This only decides what
 * the panel shows: what a person may do still comes from their roles and gates.
 */
final class RoleSwitch
{
    public const OWN = 'own';

    public const REVIEWER = 'reviewer';

    private const SESSION = 'working_as';

    private const SHARED_PAGES = ['notifications.*', 'profile.*'];

    /** Has the Reviewer role, or has been given something to review. */
    public static function isReviewer(User $user): bool
    {
        return ! $user->isSystemAdmin()
            && ($user->is_reviewer || SeedReviewerAssignment::where('reviewer_id', $user->id)->whereNull('removed_at')->exists());
    }

    /** The role for this page, remembered for the pages both roles share. */
    public static function current(User $user): string
    {
        if (! self::isReviewer($user)) {
            return self::OWN;
        }
        if (! request()->routeIs(...self::SHARED_PAGES)) {
            session([self::SESSION => request()->routeIs('seed.reviews.*') ? self::REVIEWER : self::OWN]);
        }

        return session(self::SESSION, self::OWN);
    }

    /** Whether a role has been opened since signing in. Until then, home may pick the one with work. */
    public static function chosen(): bool
    {
        return session()->has(self::SESSION);
    }

    /**
     * After signing in, someone who only reviews starts on their reviews (and, the first time,
     * the reviewer declaration). Once they switch roles, home is their own pages.
     */
    public static function startsAtReviews(User $user): bool
    {
        return ! self::chosen()
            && SeedReviewerAssignment::where('reviewer_id', $user->id)->whereNull('removed_at')->exists()
            && ! SeedApplication::where('pi_id', $user->id)->exists()
            && ! (config('gmu.external_grants') && Proposal::where('lead_pi_id', $user->id)
                ->orWhereHas('teamMembers', fn ($q) => $q->where('user_id', $user->id))->exists());
    }

    /**
     * The roles to switch between; one entry means no switcher.
     *
     * @return array<string, array{label: string, about: string, url: string}>
     */
    public static function options(User $user): array
    {
        $role = $user->role?->name;
        $own = [self::OWN => [
            'label' => RoleLook::label($role, $user->role?->display_name),
            'about' => match (true) {
                in_array($role, User::RESEARCH_ROLES, true) => 'Your applications',
                $user->can('manage-seed-grants')            => 'Calls and decisions',
                RoleLook::isApprover($role)                 => 'Your approvals',
                default                                     => 'Your own pages',
            },
            'url'   => route('dashboard'),
        ]];

        return self::isReviewer($user)
            ? $own + [self::REVIEWER => ['label' => 'Reviewer', 'about' => 'Review for GMU', 'url' => route('seed.reviews.index')]]
            : $own;
    }
}
