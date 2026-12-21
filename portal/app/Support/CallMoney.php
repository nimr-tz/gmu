<?php

namespace App\Support;

use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedApproval;
use App\Models\Seed\SeedCall;
use App\Support\SeedGrant as S;
use Illuminate\Support\Collection;

/**
 * A call's money as GMU weighs it when signing off: what is approved, what the DRCP and the DG
 * hold, and what that leaves. The desk and the ranking both read it here, so they always agree.
 */
final class CallMoney
{
    /**
     * @param  Collection  $applications  every application of the call, with budgetItems
     * @return array{envelope:int, approved:int, ahead:int, left:?int}  left is null when the call's funds are not set
     */
    public static function of(SeedCall $call, Collection $applications): array
    {
        $approved = (int) $applications->whereIn('status', S::APPROVED_STATUSES)->sum('approved_amount');
        $ahead = (int) $applications->whereIn('status', [S::WITH_DRCP, S::WITH_DG])->sum(fn ($a) => $a->budgetTotal('proposal'));

        return ['envelope' => (int) $call->envelope, 'approved' => $approved, 'ahead' => $ahead,
            'left' => $call->envelope ? (int) $call->envelope - $approved - $ahead : null];
    }

    /** How many of these amounts, best first, the money left covers. A call with no set funds covers them all. */
    public static function covers(Collection $amounts, ?int $left): int
    {
        if ($left === null) {
            return $amounts->count();
        }
        $covered = 0;
        foreach ($amounts as $amount) {
            if (($left -= $amount) < 0) {
                break;
            }
            $covered++;
        }

        return $covered;
    }

    /**
     * Which recommended proposals start ticked: the best first, as far as the money left goes. One the DRCP
     * or the DG returned is left for GMU to tick, so it never goes back up with their question unanswered.
     *
     * @param  Collection  $applications  recommended ones, best first, with approvals and budgetItems
     * @return Collection<int, int>  their ids
     */
    public static function ticks(Collection $applications, ?int $left): Collection
    {
        $fresh = $applications->reject(fn ($a) => self::returned($a) !== null)->values();

        return $fresh->take(self::covers($fresh->map(fn ($a) => $a->budgetTotal('proposal')), $left))->pluck('id')->values();
    }

    /** The return a recommended proposal still has to answer: the last thing said on its way up. */
    public static function returned(SeedApplication $a): ?SeedApproval
    {
        $last = $a->status === S::RECOMMENDED ? $a->approvals->sortByDesc('id')->first() : null;

        return $last?->decision === 'returned' ? $last : null;
    }
}
