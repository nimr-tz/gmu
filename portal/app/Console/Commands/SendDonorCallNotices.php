<?php

namespace App\Console\Commands;

use App\Models\FundingCall;
use App\Services\DonorCalls;
use Illuminate\Console\Command;

/**
 * Every morning: tell staff about donor calls whose opening date has come, remind them
 * 3, 2 and 1 days before a call's interest deadline (the owner, 15 Dec 2026), and tell the
 * PI and the coordinator, once, when a first draft is past the call's date for it (16 Dec).
 */
class SendDonorCallNotices extends Command
{
    protected $signature = 'gmu:donor-call-notices';

    protected $description = 'Announce donor calls on their opening date, remind staff before the interest deadline, flag late drafts and late reviews';

    public function handle(DonorCalls $calls, \App\Services\DonorProposals $proposals): int
    {
        $opened = 0;
        $reminded = 0;

        FundingCall::where('status', 'open')->with('donor')->each(function (FundingCall $call) use ($calls, &$opened, &$reminded) {
            $opened += (int) $calls->announceIfLive($call);
            $reminded += $calls->remindIfDue($call);
        });

        $late = 0;
        \App\Models\Proposal::with('fundingCall', 'leadPi')->whereNull('draft_late_told_at')->whereNull('ready_for_review_at')
            ->whereIn('status', ['concept', 'under_development'])->where('review_round', 0)
            ->each(function (\App\Models\Proposal $proposal) use ($proposals, &$late) {
                $late += (int) $proposals->tellIfDraftLate($proposal);
            });

        // A review past its due day: the reviewer and the coordinator are told once (the owner, 16 Dec 2026).
        $lateReviews = 0;
        \App\Models\ProposalReview::with('proposal', 'reviewer')->whereNull('late_told_at')->whereNotNull('reviewer_id')->where('status', 'pending')
            ->whereIn('review_type', array_keys(\App\Models\Proposal::TRACKS))->whereDate('due_on', '<', today())
            ->each(function (\App\Models\ProposalReview $review) use ($proposals, &$lateReviews) {
                $lateReviews += (int) $proposals->tellIfReviewLate($review);
            });

        $this->info(sprintf('%s: %d %s announced, %d reminders sent, %d late %s and %d late %s flagged.', now()->format('j M Y H:i'), $opened, $opened === 1 ? 'call' : 'calls', $reminded, $late, $late === 1 ? 'draft' : 'drafts', $lateReviews, $lateReviews === 1 ? 'review' : 'reviews'));

        return self::SUCCESS;
    }
}
