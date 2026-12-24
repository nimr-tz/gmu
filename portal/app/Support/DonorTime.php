<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * How the days of a donor application are shared out (the owner, 24 Dec 2026): the same shares for
 * every call, from the day the lead says "I'm applying" to the donor's closing date.
 *
 *   team 10%, draft 45%, reviewers 12%, the lead's changes 8%, extra time 5%, DRCP 5%, DG 5%, spare 10%
 *
 * The end is counted back from the closing date, with at least 3 working days each for the DRCP and
 * the DG; the steps before share what is left. The extra time pays for the back and forth: each time
 * GMU sends a proposal back, the lead gets half of the days left before it must go to the DRCP, and
 * with fewer than 2 left it cannot go back again. Days saved by finishing early are added to it.
 */
final class DonorTime
{
    /** At or below this many days GMU is told straight away that time is too short. */
    public const SHORT = 21;

    /** The steps with their share, as the lead's "Your time" page lists them: key => [what, who, whose time]. */
    public const STEPS = [
        'team'    => ['Choose your team', 'You', 'lead'],
        'draft'   => ['Write the draft', 'You and your team', 'lead'],
        'reviews' => ['Reviewers write their comments', 'A scientist and the finance officer', 'other'],
        'changes' => ['Make the changes', 'You and your team', 'lead'],
        'up'      => ['Extra time, if GMU sends it back again', 'You and your team', 'extra'],
        'drcp'    => ['The DRCP approves', 'DRCP', 'other'],
        'dg'      => ['The Director General approves', 'Director General', 'other'],
        'closes'  => ['Apply to the donor', 'You', 'lead'],
    ];

    /** @param array<string, CarbonImmutable> $dates the last day of each step in STEPS */
    private function __construct(public readonly CarbonImmutable $starts, public readonly int $days, public readonly array $dates) {}

    public static function between(CarbonInterface $starts, CarbonInterface $closes): self
    {
        $starts = CarbonImmutable::instance($starts)->startOfDay();
        $closes = CarbonImmutable::instance($closes)->startOfDay();
        $days = max(0, (int) $starts->diffInDays($closes, false));
        $share = fn (int $percent) => max(1, (int) round($days * $percent / 100));

        $dg = self::workday($closes->subDays($share(10)));
        $drcp = self::workday($dg->subDays($share(5)))->min(self::workingDaysBefore($dg, 3));
        $up = self::workday($drcp->subDays($share(5)))->min(self::workingDaysBefore($drcp, 3))->max($starts);
        $room = (int) $starts->diffInDays($up, false);
        $by = fn (int $percent) => $starts->addDays((int) round($room * $percent / 80));

        return new self($starts, $days, ['team' => $by(10), 'draft' => $by(55), 'reviews' => $by(67), 'changes' => $by(75), 'up' => $up, 'drcp' => $drcp->max($starts), 'dg' => $dg->max($starts), 'closes' => $closes]);
    }

    /** A consortium: NIMR's part to GMU, and GMU's answer, by the same rule counted back from the closing date. */
    public static function consortium(CarbonInterface $starts, CarbonInterface $closes): array
    {
        $dates = self::between($starts, $closes)->dates;

        return ['part' => $dates['drcp'], 'answer' => $dates['dg']];
    }

    public function isShort(): bool
    {
        return $this->days <= self::SHORT;
    }

    /** Each step for the lead's page: [what, who, whose, days, last day]. */
    public function steps(): array
    {
        $from = $this->starts;
        $rows = [];
        foreach (self::STEPS as $key => [$what, $who, $whose]) {
            $rows[$key] = [$what, $who, $whose, max(0, (int) $from->diffInDays($this->dates[$key], false)), $this->dates[$key]];
            $from = $this->dates[$key];
        }

        return $rows;
    }

    /**
     * When a step that starts today ends: as many days as the plan gives it, so a step begun early
     * ends early, and never past its planned day unless that would leave less than 2 days.
     */
    public function due(string $step): CarbonImmutable
    {
        $keys = array_keys(self::STEPS);
        $before = $this->dates[$keys[array_search($step, $keys, true) - 1]];
        $today = CarbonImmutable::today();
        $end = self::workday($today->addDays(max(2, (int) $before->diffInDays($this->dates[$step], false))));

        return $end->min($this->dates[$step])->max($today->addDays(2));
    }

    /** How many days the lead would get if GMU sent it back now; 0 when it can no longer go back. */
    public function returnDays(): int
    {
        $left = (int) CarbonImmutable::today()->diffInDays($this->dates['up'], false);

        return $left >= 2 ? (int) ceil($left / 2) : 0;
    }

    /** That day itself, or the Friday before when it falls on a weekend. */
    private static function workday(CarbonImmutable $day): CarbonImmutable
    {
        while ($day->isWeekend()) {
            $day = $day->subDay();
        }

        return $day;
    }

    /** The day before the last $count working days that end on $day. */
    private static function workingDaysBefore(CarbonImmutable $day, int $count): CarbonImmutable
    {
        while ($count > 0) {
            $count -= $day->isWeekend() ? 0 : 1;
            $day = $day->subDay();
        }

        return self::workday($day);
    }
}
