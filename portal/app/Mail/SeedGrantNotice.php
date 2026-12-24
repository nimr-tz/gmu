<?php

namespace App\Mail;

use App\Models\Seed\SeedApplication;
use App\Models\Seed\SeedCall;
use App\Models\User;
use App\Support\NotificationLook;
use App\Support\ResultLetter;
use App\Support\SeedGrant as S;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The email copy of a seed grant notification, from the owner's "Email" design: the same
 * headline and message the person sees in the portal, a band in the colour of who it is for
 * (staff blue, reviewers emerald, approvers indigo, GMU the Coordinator's plum, decisions ink), the key facts,
 * one button to the page where they act, and why they got it.
 */
class SeedGrantNotice extends Mailable
{
    /** Inline colours for each kind (emails need hex; copied from the tokens). */
    public const KINDS = [
        'action'   => ['band' => '#1D4FC4', 'muted' => '#BCD0FB', 'chip' => '#F59E0B', 'chipInk' => '#451A03', 'kicker' => 'Action needed'],
        'deadline' => ['band' => '#1D4FC4', 'muted' => '#BCD0FB', 'chip' => 'rgba(255,255,255,0.16)', 'chipInk' => '#FFFFFF', 'kicker' => 'Reminder'],
        'call'     => ['band' => '#1D4FC4', 'muted' => '#BCD0FB', 'chip' => 'rgba(255,255,255,0.16)', 'chipInk' => '#FFFFFF', 'kicker' => 'New call'],
        'review'   => ['band' => '#047857', 'muted' => '#A7F3D0', 'chip' => 'rgba(255,255,255,0.16)', 'chipInk' => '#FFFFFF', 'kicker' => 'Review assigned'],
        'approval' => ['band' => '#4338CA', 'muted' => '#C7D2FE', 'chip' => 'rgba(255,255,255,0.16)', 'chipInk' => '#FFFFFF', 'kicker' => 'Awaiting decision'],
        'copy'     => ['band' => '#4338CA', 'muted' => '#C7D2FE', 'chip' => 'rgba(255,255,255,0.16)', 'chipInk' => '#FFFFFF', 'kicker' => 'For your information'],
        'outcome'  => ['band' => '#18181B', 'muted' => '#A1A1AA', 'chip' => 'rgba(255,255,255,0.16)', 'chipInk' => '#FFFFFF', 'kicker' => 'Decision'],
        'gmu'      => ['band' => '#6D1F5E', 'muted' => '#EBC9E1', 'chip' => '#F59E0B', 'chipInk' => '#451A03', 'kicker' => 'Action needed'],
        'update'   => ['band' => '#18181B', 'muted' => '#A1A1AA', 'chip' => 'rgba(255,255,255,0.16)', 'chipInk' => '#FFFFFF', 'kicker' => 'Update'],
    ];

    /**
     * @param  array<string, string>  $style  one of KINDS
     * @param  array<int, array{0:string,1:string}>  $facts
     */
    public function __construct(
        public string $recipientName,
        public string $headline,
        public string $body,
        public string $actionUrl,
        public string $reference,
        public string $button,
        public array $style,
        public array $facts,
        public string $why,
        // How they sign in, for the line under the button; and whether the portal holds a copy.
        public string $signIn = 'with NREIMS',
        public bool $inPortal = true,
        // The shortlisted notes, in leadership's copy: [title, who and where].
        public array $list = [],
        // How a letter ends, under the button; empty for an ordinary notice.
        public string $closing = '',
    ) {}

    /** The email for one person about one application or call. */
    public static function for(User $user, string $type, string $headline, string $body, SeedApplication|SeedCall $subject): self
    {
        $application = $subject instanceof SeedApplication ? $subject : null;
        $audience = NotificationLook::audience($type, $user, $subject);

        // The band follows who it is for; a reminder keeps that colour and says "Reminder".
        $kind = match ($audience) {
            'copy'      => 'copy',
            'call'      => 'call',
            'reviewer'  => 'review',
            'approver'  => 'approval',
            'applicant' => match (true) {
                $type === 'seed_agreement' && $application->status === S::AGREEMENT_ISSUED => 'action',
                in_array($type, ['seed_reminder', 'seed_reopened'], true) => 'deadline',
                in_array($type, ['seed_decision', 'seed_screened', 'seed_approved'], true) => 'outcome',
                default => 'update',
            },
            'gmu'       => $type === 'seed_approved' ? 'outcome' : 'gmu',
            default     => 'update',
        };
        $style = self::KINDS[$kind];
        if ($type === 'seed_reminder' && $kind === 'review') {
            $style['kicker'] = 'Reminder';
        }
        if ($type === 'seed_decision' && $application->status === S::SHORTLISTED) {
            $style['kicker'] = 'Shortlisted';
        }
        $letter = $type === 'seed_decision' && in_array($application->status, [S::SHORTLISTED, S::CONCEPT_DECLINED], true);
        if ($letter && $application->status === S::CONCEPT_DECLINED) {
            $style['kicker'] = 'Your result';
        }
        if ($type === 'seed_review_withdrawn') {
            $style['kicker'] = 'Review ended';
        }

        return new self(
            $user->name, $headline, $body,
            (string) NotificationLook::url($type, $user, $subject),
            $application ? $application->reference : 'Call ' . $subject->code,
            NotificationLook::button($type, $user, $subject),
            $style,
            self::facts($kind, $type, $application, $subject, $user),
            NotificationLook::why($type, $user, $subject),
            list: $kind === 'copy' ? self::shortlisted($subject) : [],
            closing: $letter ? ResultLetter::CLOSING : '',
        );
    }

    /** @return array<int, array{0:string,1:string}> */
    private static function facts(string $kind, string $type, ?SeedApplication $application, SeedApplication|SeedCall $subject, User $user): array
    {
        if ($kind === 'copy') {
            return $subject->proposal_deadline && self::shortlisted($subject) ? [['Full proposals due', $subject->proposal_deadline->format('j M Y')]] : [];
        }
        if ($subject instanceof SeedCall) {
            return array_values(array_filter([
                $subject->concept_deadline ? ['Concept notes close', $subject->concept_deadline->format('j M Y') . ', end of day EAT'] : null,
                ['Award', 'TZS ' . number_format($subject->min_amount / 1e6, 1) . 'M – ' . number_format($subject->max_amount / 1e6, 1) . 'M'],
            ]));
        }

        $round = $application->openRound();
        $means = $application->meanScores();

        return array_values(array_filter(match (true) {
            $kind === 'action'   => [['Award', S::tzs($application->approved_amount)], ['Project', $application->title]],
            // A concept note: this reviewer's own 48 hours; a full proposal: the round's due day.
            $kind === 'review'   => [($own = $application->assignments()->where('reviewer_id', $user->id)->where('stage', 'concept')->active()->latest('id')->first()?->due_at) && $round?->stage === 'concept'
                ? [$own->isPast() ? 'Your time ended' : 'Your time ends', $own->format('j M Y H:i') . ' EAT']
                : ($round?->due_at ? ['Review due', $round->due_at->format('j M Y')] : null)],
            $kind === 'deadline' => [($due = NotificationLook::deadline($application)) ? ['Deadline', $due] : null],
            $type === 'seed_reviews_late' => [$round?->due_at ? ['Reviews were due', $round->due_at->format('j M Y')] : null],
            $kind === 'approval' => [[$application->reference, ($means ? 'Mean ' . $means['total'] . ' · ' : '') . 'TZS ' . number_format($application->requestedAmount() / 1e6, 1) . 'M']],
            $type === 'seed_decision' && $application->status === S::SHORTLISTED => [['Full proposal due', NotificationLook::deadline($application) ?? 'GMU will tell you']],
            $type === 'seed_decision' && ($due = $application->latestRound()?->response_due_at) => [['Response due', $due->format('j M Y')]],
            default              => [],
        }));
    }

    /** @return list<array{0:string,1:string}> the call's shortlisted notes */
    private static function shortlisted(SeedCall $call): array
    {
        return $call->applications()->with('pi:id,name,research_center')->whereNotIn('status', S::CONCEPT_STATUSES)->orderBy('reference')->get()
            ->map(fn (SeedApplication $a) => [(string) $a->title, collect([$a->reference, $a->pi?->name, $a->pi?->research_center])->filter()->implode(' · ')])->all();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->headline);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.seed-grant-notice');
    }
}
