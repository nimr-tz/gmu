<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * A donor call's target date for every step, counted back from the donor's deadline (the
 * owner, 16 Dec 2026). The time is shared out so no step gets too much while another gets
 * too little: interest 5%, team 10%, draft 45%, reviews and revision 20%, DRCP 5%, DG 5%,
 * and 10% spare before the donor's deadline. Interest, the DRCP and the DG each get at
 * least 3 working days. The dates are targets the planning officer can change, not blocks.
 */
final class CallDates
{
    /** The steps in order: field => [plain name, share of the time]. */
    public const STEPS = [
        'interest_deadline' => ['Interest closes', 5],
        'team_due'          => ['Team chosen', 10],
        'draft_due'         => ['Draft sent to GMU', 45],
        'review_due'        => ['Reviews and revision done', 20],
        'drcp_due'          => ['DRCP approves', 5],
        'dg_due'            => ['DG approves', 5],
    ];

    public const SPARE = 10;

    public const MIN_WORKING_DAYS = 3;

    /**
     * Suggested dates from the day the call opens to the donor's deadline, or null when
     * there is too little time to share out (the planning officer then sets them by hand).
     *
     * @return array<string, string>|null  field => Y-m-d
     */
    public static function suggest(CarbonInterface|string $start, CarbonInterface|string $deadline): ?array
    {
        $start = Carbon::parse($start)->startOfDay();
        $deadline = Carbon::parse($deadline)->startOfDay();
        $days = (int) $start->diffInDays($deadline, false);

        if ($days < 1) {
            return null;
        }

        $share = fn (int $percent) => (int) round($days * $percent / 100);

        // Interest from the front; the DG, the DRCP and the spare from the back.
        $interest = self::atLeast($start, $share(self::STEPS['interest_deadline'][1]), forward: true);
        $dg = $deadline->copy()->subDays($share(self::SPARE));
        $drcp = self::atLeast($dg, $share(self::STEPS['dg_due'][1]), forward: false);
        $review = self::atLeast($drcp, $share(self::STEPS['drcp_due'][1]), forward: false);

        // What is left between interest and the reviews goes to team, draft and reviews: 10:45:20.
        $left = (int) $interest->diffInDays($review, false);
        if ($left < 3) {
            return null;
        }

        $team = $interest->copy()->addDays(max(1, (int) round($left * 10 / 75)));
        $draft = $team->copy()->addDays(max(1, (int) round($left * 45 / 75)));
        if ($draft->gte($review)) {
            return null;
        }

        return collect(compact('interest', 'team', 'draft', 'review', 'drcp', 'dg'))
            ->mapWithKeys(fn (Carbon $date, string $key) => [($key === 'interest' ? 'interest_deadline' : $key . '_due') => $date->toDateString()])
            ->all();
    }

    /** $days calendar days from $from, but never fewer than the minimum working days. */
    private static function atLeast(Carbon $from, int $days, bool $forward): Carbon
    {
        $byShare = $forward ? $from->copy()->addDays($days) : $from->copy()->subDays($days);
        $byWorking = $forward ? $from->copy()->addWeekdays(self::MIN_WORKING_DAYS) : $from->copy()->subWeekdays(self::MIN_WORKING_DAYS);

        return $forward ? $byShare->max($byWorking) : $byShare->min($byWorking);
    }
}
