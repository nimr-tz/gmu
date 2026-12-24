<?php

namespace App\Support;

use App\Models\Award;
use App\Models\DonorApplication;
use App\Models\DonorRequest;
use App\Models\Seed\SeedApplication;
use App\Models\User;
use App\Support\SeedGrant as S;
use Illuminate\Support\Collection;

/**
 * The Staff side panel: plain links only, while people get to know the system (the owner, 24 Dec
 * 2026). The cards of their running applications (components/staff-applications) and the Resources
 * group are set aside, not dropped; applications() still feeds the dashboard.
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
        $seed = SeedApplication::with(['call', 'rounds'])->where('pi_id', $user->id)
            ->whereNotIn('status', [...S::CLOSED_STATUSES, S::AWARDED])->latest('id')->get()
            ->reject(fn (SeedApplication $a) => $a->submissionClosed())->map(fn (SeedApplication $a) => self::card($a));
        $donor = DonorNext::mine($user)->filter->isRunning()->map(fn (DonorApplication $a) => self::donorCard($a, $user));
        $running = $seed->toBase()->concat($donor)->sortByDesc('needs')->values();

        return ['shown' => $running->take(self::SHOWN), 'more' => max(0, $running->count() - self::SHOWN)];
    }

    /** One internal grant application: what is next, who for, and by when. */
    private static function card(SeedApplication $a): array
    {
        $task = ApplicantView::task($a);
        [$label, $date] = ApplicantView::cardDate($a);
        // Beside a date only when it is still ahead of them; the submission date is on the application page.
        $reviews = ! $task && $label === 'Reviews due' && $date;

        return [
            'url' => route('seed.applications.show', $a), 'on' => self::opened('seed.applications.*', SeedApplication::class, $a->id), 'reference' => $a->reference,
            'title' => $a->title ?: 'Untitled concept note', 'status' => $a->statusLabel(), 'tone' => $a->statusTone(), 'step' => $a->trackIndex(), 'steps' => count(S::TRACK),
            'needs'       => $task !== null,
            'next'        => $task ? $task[0] : ($reviews ? $label : ApplicantView::waiting($a)[0]),
            // A returned note may come back after the deadline: then the old date says nothing.
            'date'        => $task ? ($a->isReturned() && Days::isPast($task[1]) ? null : $task[1]) : ($reviews ? $date : null),
        ];
    }

    private static function donorCard(DonorApplication $a, User $user): array
    {
        $next = DonorNext::of($a, $user);

        return ['url' => route('donor.applications.show', $a), 'on' => self::opened('donor.applications.*', DonorApplication::class, $a->id), 'reference' => $a->reference(),
            'title' => $a->name(), 'status' => $a->statusLabel(), 'tone' => $a->statusTone(), 'step' => $a->step(), 'steps' => count($a->steps()),
            'needs' => $next['needs'], 'next' => $next['words'], 'date' => $next['more'] ? $a->due_on : null];
    }

    /** Whether the page they are on is this application's. */
    private static function opened(string $routes, string $model, int $id): bool
    {
        $open = request()->routeIs($routes) ? request()->route('application') : null;

        return ($open instanceof $model ? $open->id : (int) $open) === $id;
    }

    /**
     * The panel's entries: heading => items as in SeedNav. Dashboard, then everything that is theirs in
     * one place, then internal grants and donor grants apart (the owner, 24 Dec 2026).
     */
    public static function groups(User $user): array
    {
        $calls = [['Internal grant calls', route('seed.calls.index'), 'megaphone', 'seed.calls.*|seed.call', null, false]];
        $home = [['Dashboard', route('dashboard'), 'layout-dashboard', 'dashboard', null, false]];
        $mine = [
            ['My grants', route('my-grants'), 'file-text', 'my-grants|seed.applications.*|donor.applications.*', null, false],
        ];
        if (! config('gmu.external_grants')) {
            return ['Home' => $home, 'My work' => $mine, 'Internal grants' => $calls];
        }

        $donor = collect(DonorNav::groups($user))->map(fn ($items) => array_map(fn ($i) => [...$i, false], $items));
        // Proposals and awards from before "I'm applying" show only to those who have some.
        $own = collect($donor['Donor funding (external)'])->reject(fn ($i) => $i[0] === 'Funding calls')->values()->all();
        $teams = DonorRequest::open()->whereHas('application', fn ($q) => $q->running())->count();

        return ['Home' => $home,
            'My work' => [...$mine, ...$own],
            'Internal grants' => $calls,
            'Donor grants' => [['Donor calls', route('calls.index'), 'globe', 'calls.*|donor.apply|donor.tell', null, false],
                ['Regular calls', route('donor.regular'), 'calendar', 'donor.regular*', null, false],
                ['Join a team', route('donor.teams'), 'users', 'donor.teams', $teams ?: null, false]]];
    }

    /** Whether they lead or work on an award: until then My awards and My reports are empty pages. */
    public static function hasAwards(User $user): bool
    {
        return Award::whereHas('proposal', fn ($q) => $q->where('lead_pi_id', $user->id)
            ->orWhereHas('teamMembers', fn ($t) => $t->where('user_id', $user->id)))->exists();
    }
}
