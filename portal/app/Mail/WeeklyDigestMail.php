<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * GMU's Monday digest, from the owner's external grant pages design ("Email: weekly
 * digest"): what waits on GMU, what is overdue and due in 14 days, new interest in
 * funding calls and the awards that need attention, across the seed grant and donor
 * funding. Then what was new this week (slide 15 of the GMU concept).
 */
class WeeklyDigestMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param int   $waiting    rows waiting on GMU (App\Support\GmuWaiting)
     * @param array $overdue    [['label', 'ref', 'since' => date]]
     * @param array $upcoming   [['label', 'ref', 'due' => date]], nearest first
     * @param array $interest   [['title', 'week', 'all']]
     * @param array $attention  [['title', 'state', 'note']]
     * @param array $thisWeek   new_calls, new_awards, submissions: [['title', 'note']]
     */
    public function __construct(
        public string $recipientName,
        public int    $waiting,
        public array  $overdue,
        public array  $upcoming,
        public array  $interest = [],
        public array  $attention = [],
        public array  $thisWeek = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'GMU weekly digest, ' . now()->format('j M Y'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.weekly-digest');
    }
}
