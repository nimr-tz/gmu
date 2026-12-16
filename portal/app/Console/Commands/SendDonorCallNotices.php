<?php

namespace App\Console\Commands;

use App\Models\FundingCall;
use App\Services\DonorCalls;
use Illuminate\Console\Command;

/**
 * Every morning: tell staff about donor calls whose opening date has come, and remind
 * them 3, 2 and 1 days before a call's interest deadline (the owner, 15 Dec 2026).
 */
class SendDonorCallNotices extends Command
{
    protected $signature = 'gmu:donor-call-notices';

    protected $description = 'Announce donor calls on their opening date and remind staff before the interest deadline';

    public function handle(DonorCalls $calls): int
    {
        $opened = 0;
        $reminded = 0;

        FundingCall::where('status', 'open')->with('donor')->each(function (FundingCall $call) use ($calls, &$opened, &$reminded) {
            $opened += (int) $calls->announceIfLive($call);
            $reminded += $calls->remindIfDue($call);
        });

        $this->info(sprintf('%s: %d %s announced, %d reminders sent.', now()->format('j M Y H:i'), $opened, $opened === 1 ? 'call' : 'calls', $reminded));

        return self::SUCCESS;
    }
}
