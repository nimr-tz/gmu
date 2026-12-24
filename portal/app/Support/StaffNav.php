<?php

namespace App\Support;

use App\Models\Award;
use App\Models\Seed\SeedApplication;
use App\Models\User;
use App\Support\SeedGrant as S;
use Illuminate\Support\Collection;

/**
 * The Staff side panel (components/staff-applications and the entries under it): the person's
 * own applications still running, each with where it stands and what is due, before any link.
 * Entries that would open an empty page stay out until there is something behind them.
 */
final class StaffNav
{
    /** How many applications the panel shows; My grants lists them all. */
    public const SHOWN = 3;

    public static function isStaff(User $user): bool
    {
        return in_array($user->role?->name, User::RESEARCH_ROLES, true);
    }

    /** Whether this page is being read by staff as staff: not another role, and not on their reviews. */
    public static function viewing(): bool
    {
        $seen = request()->attributes;
        if (! $seen->has('staff-viewing')) {
            $user = auth()->user();
            $seen->set('staff-viewing', $user && self::isStaff($user) && RoleSwitch::current($user) !== RoleSwitch::REVIEWER);
        }

        return $seen->get('staff-viewing');
    }

    /**
     * The person's applications still running, those that need them first. A closed one is on
     * My grants, not here: nobody needs a refusal beside every page.
     *
     * @return array{shown: Collection, more: int}
     */
    public static function applications(User $user): array
    {
        $running = SeedApplication::with(['call', 'rounds'])->where('pi_id', $user->id)
            ->whereNotIn('status', [...S::CLOSED_STATUSES, S::AWARDED])->latest('id')->get()
            ->reject(fn (SeedApplication $a) => $a->submissionClosed())
            ->sortByDesc(fn (SeedApplication $a) => ApplicantView::needsYou($a))->values();

        return ['shown' => $running->take(self::SHOWN)->map(fn (SeedApplication $a) => self::card($a)), 'more' => max(0, $running->count() - self::SHOWN)];
    }

    /** One application: what is next, who for, and by when. */
    private static function card(SeedApplication $a): array
    {
        $task = ApplicantView::task($a);
        [$label, $date] = ApplicantView::cardDate($a);
        // Beside a date only when it is still ahead of them; the submission date is on the application page.
        $reviews = ! $task && $label === 'Reviews due' && $date;

        return [
            'application' => $a,
            'needs'       => $task !== null,
            'next'        => $task ? $task[0] : ($reviews ? $label : ApplicantView::waiting($a)[0]),
            // A returned note may come back after the deadline: then the old date says nothing.
            'date'        => $task ? ($a->isReturned() && Days::isPast($task[1]) ? null : $task[1]) : ($reviews ? $date : null),
        ];
    }

    /**
     * The panel's entries: heading => items as in SeedNav. One Calls group for everyone, seed grant
     * and donor; the person's own donor work only once there is some.
     */
    public static function groups(User $user): array
    {
        $calls = [['Internal grant calls', route('seed.calls.index'), 'megaphone', 'seed.calls.*|seed.call', null, false]];
        $home = [
            ['Dashboard', route('dashboard'), 'layout-dashboard', 'dashboard', null, false],
            ['My grants', route('my-grants'), 'file-text', 'my-grants', null, false],
        ];
        if (! config('gmu.external_grants')) {
            return ['Home' => $home, 'Calls' => $calls];
        }

        $donor = collect(DonorNav::groups($user))->map(fn ($items) => array_map(fn ($i) => [...$i, false], $items));
        $own = collect($donor['Donor funding (external)'])->reject(fn ($i) => $i[0] === 'Funding calls')->values()->all();

        return ['Home' => $home,
            'Calls' => [...$calls, ['Donor calls', route('calls.index'), 'globe', 'calls.*', null, false]],
            'My donor funding' => $own,
            'Resources' => $donor['Resources'] ?? []];
    }

    /** Whether they lead or work on an award: until then My awards and My reports are empty pages. */
    public static function hasAwards(User $user): bool
    {
        return Award::whereHas('proposal', fn ($q) => $q->where('lead_pi_id', $user->id)
            ->orWhereHas('teamMembers', fn ($t) => $t->where('user_id', $user->id)))->exists();
    }
}
