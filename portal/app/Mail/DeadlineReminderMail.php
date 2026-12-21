<?php

namespace App\Mail;

use App\Models\ComplianceCalendar;
use App\Models\EthicsRenewal;
use App\Models\Report;
use App\Support\Days;
use App\Support\DonorLook;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * A donor-funding deadline reminder, from the owner's external grant pages design
 * ("Email: deadline reminder"): one deadline with its key facts and one button, or
 * a short list when several fall due in the same window. The lead PI gets it with the
 * staff blue band; GMU's copy (office) carries the Coordinator's plum band.
 */
class DeadlineReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param array $reminders items from report(), compliance() or ethics()
     * @param int   $daysWindow 60, 30, 14 or 7
     * @param bool  $office     GMU's copy rather than the lead PI's
     */
    public function __construct(
        public string $recipientName,
        public array  $reminders,
        public int    $daysWindow,
        public bool   $office = false,
    ) {}

    public static function report(Report $report): array
    {
        $award = $report->award;

        return self::item('report', $report->title, $report->due_date, $award, [
            'detail' => $report->period_start ? DonorLook::period($report->period_start, $report->period_end) : DonorLook::reportType($report->report_type),
            'url'    => route('reports.show', $report),
        ]);
    }

    public static function compliance(ComplianceCalendar $item): array
    {
        return self::item('compliance', $item->title, $item->due_date, $item->award, [
            'detail' => ucfirst(str_replace('_', ' ', (string) $item->deliverable_type)),
            'url'    => $item->award ? route('awards.show', $item->award) : url('/awards'),
        ]);
    }

    public static function ethics(EthicsRenewal $renewal): array
    {
        return self::item('ethics', 'Ethics approval ' . $renewal->ethics_number, $renewal->expiry_date, $renewal->award, [
            'detail' => $renewal->ethics_number,
            'body'   => $renewal->issuing_body,
            'url'    => $renewal->award ? route('awards.show', $renewal->award) : url('/awards'),
        ]);
    }

    private static function item(string $type, string $label, $due, $award, array $extra): array
    {
        return [
            'type'        => $type,
            'label'       => $label,
            'due'         => $due,
            'days'        => Days::until($due),
            'award_title' => $award?->title,
            'award_ref'   => $award?->reference(),
            'donor'       => $award?->donor?->name,
            'pi'          => $award?->proposal?->leadPi?->name,
        ] + $extra;
    }

    /** "in 9 days", "today", "tomorrow". */
    public static function dueIn(array $item): string
    {
        return Days::describe($item['due']);
    }

    public function envelope(): Envelope
    {
        $first = $this->reminders[0] ?? null;
        $subject = count($this->reminders) === 1 && $first
            ? $first['label'] . ($first['type'] === 'ethics' ? ' expires ' : ' due ') . self::dueIn($first)
            : count($this->reminders) . ' grant deadlines in the next ' . $this->daysWindow . ' days';

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.deadline-reminder');
    }
}
