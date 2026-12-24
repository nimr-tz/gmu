<?php

namespace App\Support;

use App\Http\Controllers\SeedGrant\ApprovalsController;
use App\Models\DonorReview;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedReviewerAssignment;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * The role a person is working in, for those with more than one (the owner, 21 and 22 Dec 2026).
 * A person may hold several roles and be a Reviewer besides, and works in one at a time: the side
 * panel shows only that role's pages, with the switcher (components/role-switch) at its top, and
 * for that request they may do only what that role may (User::workAs(), set by the UseWorkingRole
 * middleware).
 *
 * It follows the page, so a link from an email opens with the right role: a review page is
 * Reviewer, an approval is the level it waits at, and a page the role in hand may not open is
 * tried with the person's other roles before it is refused (tryAnother()). Pages every role
 * shares (notifications, the profile, settings) keep the role they were opened from.
 */
final class RoleSwitch
{
    public const REVIEWER = 'reviewer';

    /** Reviewing or not, and which of their own roles is in hand. */
    private const SESSION = 'working_as';

    private const ROLE = 'working_role';

    private const TRIED = 'roles_tried';

    private const SHARED_PAGES = ['notifications.*', 'profile.*', 'settings.*'];

    /** Has the Reviewer role, or has been given something to review. */
    public static function isReviewer(User $user): bool
    {
        return ! $user->isOnlySystemAdmin()
            && ($user->is_reviewer || SeedReviewerAssignment::where('reviewer_id', $user->id)->whereNull('removed_at')->exists() || self::donorReviews($user)->exists());
    }

    /** Donor proposals they are asked to comment on, while donor funding is switched on. */
    public static function donorReviews(User $user)
    {
        return DonorReview::where('reviewer_id', $user->id)->whereNull('left_at')->when(! config('gmu.external_grants'), fn ($q) => $q->whereRaw('1 = 0'));
    }

    /** Where a Reviewer starts: the reviews they have, the internal grant's first. */
    public static function reviewsUrl(User $user): string
    {
        return ! SeedReviewerAssignment::where('reviewer_id', $user->id)->whereNull('removed_at')->exists() && self::donorReviews($user)->exists()
            ? route('donor.reviews.index') : route('seed.reviews.index');
    }

    /** Put the right one of their roles in hand for this request. */
    public static function apply(User $user, Request $request): void
    {
        $held = $user->heldRoles();
        if ($held->count() < 2) {
            return; // nothing to choose between: their one role, as always
        }
        $name = session(self::ROLE);
        if (! $held->contains('name', $name)) {
            $name = $held->contains('name', $user->starts_as) ? $user->starts_as : $held->first()->name;
        }
        if ($request->isMethod('GET') && ($needed = self::neededBy($request, $held->pluck('name')->all(), $name))) {
            $name = $needed;
        }
        self::take($user, $name);
    }

    /** Take up one of their roles, from the switcher. */
    public static function choose(User $user, string $name): void
    {
        self::take($user, $name);
        session([self::SESSION => $name]);
        session()->forget(self::TRIED);
    }

    private static function take(User $user, string $name): void
    {
        $user->workAs($user->heldRoles()->firstWhere('name', $name));
        session([self::ROLE => $name]);
    }

    /** The held role a page plainly belongs to: Staff for their own work, an approval the level it waits at. */
    private static function neededBy(Request $request, array $held, string $current): ?string
    {
        $approver = array_values(array_intersect($held, ['drcp', 'dg']));
        // Their own application and My grants are theirs as Staff, whatever they were doing.
        $staff = array_values(array_intersect($held, User::RESEARCH_ROLES));
        if ($staff && ! in_array($current, $staff, true) && ($request->routeIs('my-grants')
            || ($request->routeIs('seed.applications.*') && self::leads($request))
            || ($request->routeIs('donor.applications.*') && ! $request->routeIs('donor.applications.files.show')))) {
            return $staff[0];
        }
        if (! $approver || ! $request->routeIs('seed.approvals.*')) {
            return null;
        }
        if ($request->routeIs('seed.approvals.index')) {
            return in_array($current, $approver, true) ? null : $approver[0];
        }
        $application = $request->route('application');
        $status = $application instanceof SeedApplication ? $application->status : SeedApplication::whereKey($application)->value('status');
        $level = array_search($status, ApprovalsController::QUEUE_STATUS, true);

        return in_array($level, $approver, true) ? $level : null;
    }

    private static function leads(Request $request): bool
    {
        $application = $request->route('application');

        return ($application instanceof SeedApplication ? $application->pi_id : SeedApplication::whereKey($application)->value('pi_id')) === $request->user()->id;
    }

    /**
     * A page the role in hand may not open: the next of their roles to try it with, or null when
     * none is left (the role they were in is then back in hand, and the page is refused).
     */
    public static function tryAnother(User $user, Request $request): ?string
    {
        $held = $user->heldRoles()->pluck('name');
        if ($held->count() < 2) {
            return null;
        }
        $url = $request->fullUrl();
        $tried = session(self::TRIED);
        if (($tried['url'] ?? null) !== $url) {
            $tried = ['url' => $url, 'roles' => [session(self::ROLE, $held->first())]];
        }
        $next = $held->diff($tried['roles'])->first();
        if ($next === null) {
            self::take($user, $tried['roles'][0]);
            session()->forget(self::TRIED);

            return null;
        }
        session([self::ROLE => $next, self::TRIED => ['url' => $url, 'roles' => [...$tried['roles'], $next]]]);

        return $next;
    }

    /** The page opened: the next refusal starts afresh. */
    public static function opened(): void
    {
        if (session()->has(self::TRIED)) {
            session()->forget(self::TRIED);
        }
    }

    /** What the side panel shows on this page: one of their roles by name, or Reviewer. */
    public static function current(User $user): string
    {
        $own = $user->role?->name;
        if (! self::isReviewer($user)) {
            return $own ?? '';
        }
        if ($own === null) {
            return self::REVIEWER; // reviewing is all they do
        }
        if (! request()->routeIs(...self::SHARED_PAGES)) {
            session([self::SESSION => request()->routeIs('seed.reviews.*', 'donor.reviews.*') ? self::REVIEWER : $own]);
        }

        return session(self::SESSION) === self::REVIEWER ? self::REVIEWER : $own;
    }

    /** Whether a role has been opened since signing in. Until then, home may pick the one with work. */
    public static function chosen(): bool
    {
        return session()->has(self::SESSION);
    }

    /**
     * After signing in, someone who only reviews starts on their reviews (and, the first time,
     * the reviewer declaration), as does anyone who chose to in their settings. Once they switch
     * roles, home is their own pages.
     */
    public static function startsAtReviews(User $user): bool
    {
        if (! self::isReviewer($user)) {
            return false;
        }
        if ($user->role === null) {
            return true;
        }
        if (self::chosen() || $user->isSystemAdmin()) {
            return false;
        }
        if ($user->starts_as !== null) {
            return $user->starts_as === self::REVIEWER;
        }

        return StaffNav::isStaff($user)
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
        $held = $user->heldRoles();
        $options = $held->mapWithKeys(fn (Role $role) => [$role->name => [
            'label' => RoleLook::label($role->name, $role->display_name),
            'about' => RoleLook::about($role->name),
            'url'   => $held->count() > 1 ? route('work-as', $role->name) : route('dashboard'),
        ]])->all();

        if (self::isReviewer($user)) {
            $options[self::REVIEWER] = ['label' => 'Reviewer', 'about' => RoleLook::about(self::REVIEWER), 'url' => self::reviewsUrl($user)];
        }

        return $options ?: ['' => ['label' => 'No role', 'about' => '', 'url' => route('dashboard')]];
    }
}
