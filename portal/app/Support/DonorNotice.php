<?php

namespace App\Support;

use App\Mail\SeedGrantNotice;
use App\Models\CallTip;
use App\Models\DonorApplication;
use App\Models\DonorReview;
use App\Models\FundingCall;
use App\Models\GmuNotification;
use App\Models\RegularCall;
use App\Models\User;

/** How a donor funding notice looks in the portal and by email: the page it opens, its icon and its button. */
final class DonorNotice
{
    /** Notices to GMU, whoever they are about. */
    private const GMU = ['donor_tip', 'donor_lead', 'donor_part', 'donor_help', 'donor_draft', 'donor_comments_in', 'donor_answered', 'donor_approved', 'donor_applied', 'donor_late'];

    public static function is(string $type): bool { return str_starts_with($type, 'donor_'); }

    /** Icon and its tile. */
    public static function icon(string $type): array
    {
        return match (true) {
            in_array($type, ['donor_late', 'donor_reminder', 'donor_help'], true) => ['clock', 'bg-warn-soft text-warn-ink'],
            in_array($type, ['donor_approval', 'donor_choose', 'donor_approved', 'donor_progress', 'donor_ready'], true) => ['check-circle', 'bg-indigo-50 text-indigo-700'],
            in_array($type, ['donor_review', 'donor_review_ended', 'donor_comments', 'donor_comments_in', 'donor_answered'], true) => ['message-square', 'bg-review-soft text-review-ink'],
            in_array($type, ['donor_asked', 'donor_offer', 'donor_offer_closed', 'donor_team', 'donor_meet', 'donor_lead'], true) => ['users', 'bg-violet-50 text-violet-700'],
            default => ['globe', 'bg-violet-50 text-violet-700'],
        };
    }

    public static function url(GmuNotification $n): string
    {
        $about = $n->related;

        return match (true) {
            in_array($n->type, self::GMU, true) => $about instanceof DonorApplication ? route('donor.proposals.show', $about) : route('donor.tips.index'),
            $about instanceof CallTip      => $about->funding_call_id ? route('calls.show', $about->funding_call_id) : route('donor.tell'),
            $about instanceof RegularCall  => route('donor.regular'),
            $about instanceof FundingCall  => route('donor.approvals.index'),
            $about instanceof DonorReview  => $n->type === 'donor_review' ? route('donor.reviews.show', $about) : route('donor.reviews.index'),
            $n->type === 'donor_approval'  => route('donor.approvals.index'),
            $n->type === 'donor_offer_closed' => route('donor.teams'),
            $about instanceof DonorApplication => route('donor.applications.show', $about),
            default => route('dashboard'),
        };
    }

    public static function button(string $type): string
    {
        return match ($type) {
            'donor_tip' => 'Check the call', 'donor_tip_answer' => 'Open it', 'donor_asked' => 'Answer yes or no', 'donor_offer' => 'See who offered',
            'donor_offer_closed' => 'See other teams', 'donor_draft' => 'Choose the reviewers', 'donor_review' => 'Read and comment', 'donor_comments_in' => 'Read the comments',
            'donor_comments' => 'Read the comments', 'donor_answered' => 'Check the new version', 'donor_approval' => 'Open the approvals', 'donor_choose' => 'Settle who leads',
            'donor_approved' => 'Add the letter', 'donor_ready' => 'Download everything', 'donor_regular' => 'See the regular calls', 'donor_review_ended' => 'Open my reviews',
            default => 'Open the application',
        };
    }

    public static function mail(GmuNotification $n, array $facts): SeedGrantNotice
    {
        $kind = match (true) {
            in_array($n->type, self::GMU, true) => 'gmu',
            in_array($n->type, ['donor_review', 'donor_review_ended'], true) => 'review',
            in_array($n->type, ['donor_approval', 'donor_choose'], true) => 'approval',
            in_array($n->type, ['donor_asked', 'donor_offer', 'donor_comments', 'donor_ready', 'donor_reminder'], true) => 'action',
            default => 'update',
        };
        $style = SeedGrantNotice::KINDS[$kind];
        $style['kicker'] = match ($n->type) { 'donor_review' => 'Comments needed', 'donor_review_ended' => 'Review ended', 'donor_applied', 'donor_lead' => 'Update', 'donor_reminder' => 'Reminder', default => $style['kicker'] };
        if ($kind === 'update') {
            $style = ['band' => '#1D4FC4', 'muted' => '#BCD0FB'] + $style;   // staff blue
        }
        $about = $n->related;
        $a = $about instanceof DonorReview ? $about->application : $about;

        return new SeedGrantNotice($n->user->name, $n->title, $n->message, self::url($n), $a instanceof DonorApplication ? $a->reference() : 'Donor funding', self::button($n->type), $style, $facts, self::why($kind));
    }

    private static function why(string $kind): string
    {
        return match ($kind) {
            'gmu' => 'You are receiving this as GMU.',
            'review' => 'You are receiving this because GMU asked you to comment.',
            'approval' => 'You are receiving this because it needs your approval.',
            default => 'You are receiving this as NIMR staff taking part in donor funding.',
        };
    }
}
