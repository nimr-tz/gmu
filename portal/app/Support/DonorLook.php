<?php

namespace App\Support;

use App\Models\Award;
use App\Models\FundingCall;
use App\Models\Proposal;
use App\Models\Report;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * How the donor funding (external grants) pages look, from the owner's
 * "NIMR Grants: external grant pages" design: the viewer's band colour,
 * amounts, dates, theme chips and the pills for each record's status.
 * These pages keep their own process; only their look is shared here.
 */
final class DonorLook
{
    /** Staff roles: their pages carry the brand blue. */
    private const STAFF = ['pi', 'research_scientist'];

    /** The 3px band over the page: GMU and finance ink, staff blue, the DRCP and the DG indigo. */
    public static function band(?User $user): string
    {
        return match (true) {
            in_array($user?->role?->name, self::STAFF, true) => 'bg-primary',
            in_array($user?->role?->name, ['drcp', 'dg'], true) => 'bg-indigo-600',
            default => 'bg-foreground',
        };
    }

    /** The page's one primary action, in the band's colour. */
    public static function action(?User $user): string
    {
        return match (true) {
            in_array($user?->role?->name, self::STAFF, true) => 'bg-primary hover:bg-blue-700',
            in_array($user?->role?->name, ['drcp', 'dg'], true) => 'bg-indigo-600 hover:bg-indigo-700',
            default => 'bg-foreground hover:bg-gray-800',
        };
    }

    /** "USD 250,000"; pence and cents only when there are some. */
    public static function money(float|string|null $amount, ?string $currency): string
    {
        $amount = (float) $amount;
        $decimals = fmod($amount, 1.0) == 0.0 ? 0 : 2;

        return strtoupper($currency ?: Money::base()) . ' ' . number_format($amount, $decimals);
    }

    public static function date(?CarbonInterface $date, bool $time = false): string
    {
        return $date ? $date->format($time ? 'j M Y H:i' : 'j M Y') : '—';
    }

    /** A theme's chip: the same theme always gets the same hue. */
    public static function theme(?string $theme): string
    {
        $hues = ['bg-pink-100 text-pink-700', 'bg-sky-100 text-sky-700', 'bg-violet-100 text-violet-700'];

        return $hues[crc32(mb_strtolower(trim((string) $theme))) % count($hues)];
    }

    /** A short label for a theme chip: "Maternal, newborn and child health" stays readable at 3 words. */
    public static function themeShort(?string $theme): string
    {
        $theme = trim((string) $theme);

        return mb_strlen($theme) > 18 ? rtrim(mb_substr($theme, 0, 16)) . '…' : $theme;
    }

    /**
     * A funding call's pill: [label, x-badge tone]. Deadlines run to the end of
     * the day, so a call whose deadline is today still reads "Closes today".
     *
     * @return array{0:string,1:string}
     */
    public static function callStatus(FundingCall $call): array
    {
        if ($call->status === 'open' && ! $call->isLive()) {
            return ['Held until ' . self::date($call->open_date), 'neutral'];
        }

        if ($call->status === 'open') {
            $days = Days::until($call->deadline);

            return match (true) {
                $call->deadline === null => ['Open', 'ok'],
                $days < 0 => ['Deadline passed', 'neutral'],
                $days === 0 => ['Closes today', 'warn'],
                $days <= 30 => ['Closes in ' . $days . ' ' . ($days === 1 ? 'day' : 'days'), 'warn'],
                default => ['Open', 'ok'],
            };
        }

        return match ($call->status) {
            'draft' => ['Draft, GMU only', 'neutral'],
            'closed' => ['Closed', 'neutral'],
            'archived' => ['Archived', 'neutral'],
            default => [ucfirst((string) $call->status), 'neutral'],
        };
    }

    /**
     * A proposal's stage pill: [label, x-badge tone]. "Approved" covers the time
     * with the DRCP and the DG, so the pill names who holds it; a proposal the PI
     * has sent to GMU, or that the DRCP or DG returned, reads "With GMU"; one the
     * coordinator sent back reads "Revision requested".
     *
     * @return array{0:string,1:string}
     */
    public static function proposalStage(Proposal $proposal): array
    {
        return match ($proposal->status) {
            'concept', 'under_development' => match (true) {
                $proposal->ready_for_review_at !== null => ['With GMU', 'warn'],
                $proposal->returned_at !== null         => ['Revision requested', 'warn'],
                $proposal->atLetterOfIntent()           => ['Letter of intent', 'neutral'],
                $proposal->status === 'concept'         => ['Concept', 'neutral'],
                default                                 => ['In development', 'neutral'],
            },
            'internal_review'   => ['Internal review', 'review'],
            'approved'          => $proposal->gmu_checked_at ? [$proposal->atLetterOfIntent() ? 'Letter of intent sent' : 'Sent to the PI', 'ok'] : match (self::awaiting($proposal)) {
                'drcp'  => ['With the DRCP', 'warn'],
                'dg'    => ['With the DG', 'warn'],
                default => $proposal->sent_to_pi_at ? ['Sent to the PI', 'ok'] : ['Approved by the DG', 'ok'],
            },
            'submitted'         => ['Submitted to donor', 'ok'],
            'awarded'           => ['Awarded', 'award'],
            'declined'          => $proposal->loi_outcome === 'not_invited' ? ['Not invited', 'danger'] : ['Not funded', 'danger'],
            'withdrawn'         => ['Withdrawn', 'neutral'],
            default             => [ucfirst(str_replace('_', ' ', (string) $proposal->status)), 'neutral'],
        };
    }

    /** Where a proposal is, in a few words, for the DRCP and the DG: "writing", "in internal review". */
    public static function whereItIs(Proposal $proposal): string
    {
        return match (true) {
            $proposal->isWithTeam()                              => ($proposal->returned_at ? 'Revising' : 'Writing') . ($proposal->atLetterOfIntent() ? ' the letter of intent' : ''),
            $proposal->status === 'approved' && $proposal->gmu_checked_at => $proposal->atLetterOfIntent() ? 'Letter of intent with the donor' : 'Sent to the PI',
            $proposal->isWithGmu()                               => 'With GMU',
            $proposal->status === 'internal_review'              => 'In internal review',
            $proposal->status === 'approved' && ! $proposal->hasApprovalAt('drcp') => 'With the DRCP',
            $proposal->status === 'approved' && ! $proposal->hasApprovalAt('dg')   => 'With the Director General',
            $proposal->status === 'approved' && $proposal->sent_to_pi_at          => 'Sent to the PI',
            $proposal->status === 'approved'                     => 'Approved by the Director General',
            default                                              => self::proposalStage($proposal)[0],
        };
    }

    /** Internal reviews that support it, of the two (technical and budget). */
    public static function reviewsDone(Proposal $proposal): int
    {
        return (int) ($proposal->approved_reviews_count
            ?? ($proposal->relationLoaded('reviews') ? $proposal->reviews->whereIn('review_type', array_keys(Proposal::TRACKS))->where('status', 'approved')->count()
                : $proposal->reviews()->whereIn('review_type', array_keys(Proposal::TRACKS))->where('status', 'approved')->count()));
    }

    /** Which sign-off holds the proposal ('drcp', 'dg') once its reviews are done, if any. */
    public static function awaiting(Proposal $proposal): ?string
    {
        if (self::reviewsDone($proposal) < count(Proposal::TRACKS)) {
            return null;
        }
        if (! $proposal->hasApprovalAt('drcp')) {
            return 'drcp';
        }

        return $proposal->hasApprovalAt('dg') ? null : 'dg';
    }

    /** An active award whose end date has passed: it waits on closeout. */
    public static function awardEnded(Award $award): bool
    {
        return $award->status === 'active' && $award->end_date !== null && Days::isPast($award->end_date);
    }

    /**
     * An award's health: [key, label, x-badge tone]. Running awards read the
     * existing traffic light (no green: on track is blue); an ended award waits
     * on closeout; suspended and terminated awards are stopped.
     *
     * @return array{0:string,1:string,2:string}
     */
    public static function awardHealth(Award $award): array
    {
        return match (true) {
            $award->status === 'completed'  => ['closed', 'Closed', 'neutral'],
            $award->status === 'suspended'  => ['stopped', 'Suspended', 'danger'],
            $award->status === 'terminated' => ['stopped', 'Terminated', 'danger'],
            self::awardEnded($award)        => ['closeout', 'Awaiting closeout', 'neutral'],
            default => match ($award->traffic_light) {
                'red'    => ['offtrack', 'Off track', 'danger'],
                'yellow' => ['atrisk', 'At risk', 'warn'],
                default  => ['ontrack', 'On track', 'ok'],
            },
        };
    }

    /**
     * An award's status pill: [label, x-badge tone].
     *
     * @return array{0:string,1:string}
     */
    public static function awardStatus(Award $award): array
    {
        return match (true) {
            $award->status === 'completed'  => ['Closed', 'neutral'],
            $award->status === 'suspended'  => ['Suspended', 'danger'],
            $award->status === 'terminated' => ['Terminated', 'danger'],
            self::awardEnded($award)        => ['Ended, awaiting closeout', 'neutral'],
            default                         => ['Active', 'ok'],
        };
    }

    /** The share of an award's period already used, 0 to 100. */
    public static function timeUsed(Award $award): int
    {
        if (! $award->start_date || ! $award->end_date) {
            return 0;
        }
        $total = max(1, $award->start_date->diffInDays($award->end_date));

        return (int) round(max(0, min(100, $award->start_date->diffInDays(now(), false) / $total * 100)));
    }

    /** "USD 620k", "USD 1.2M": for chart labels, where the full figure would crowd the bar. */
    public static function shortMoney(float|string|null $amount, ?string $currency): string
    {
        $amount = (float) $amount;
        $figure = match (true) {
            $amount >= 1_000_000 => rtrim(rtrim(number_format($amount / 1_000_000, 1), '0'), '.') . 'M',
            $amount >= 1_000     => number_format($amount / 1_000) . 'k',
            default              => number_format($amount),
        };

        return trim(($currency ?? '') . ' ' . $figure);
    }

    /** The meter colour for a health tone. */
    public static function meterTone(string $tone): string
    {
        return ['ok' => 'primary', 'warn' => 'warn', 'danger' => 'danger'][$tone] ?? 'muted';
    }

    /** "1 Jul 2024 to 30 Jun 2027". */
    public static function period(?CarbonInterface $start, ?CarbonInterface $end): string
    {
        return self::date($start) . ' to ' . self::date($end);
    }

    /**
     * A donor report's status: [key, label, x-badge tone], in the words of the
     * owner's Reports design. A report still pending past its due date is overdue;
     * one with a file but not yet sent to GMU is a draft.
     *
     * @return array{0:string,1:string,2:string}
     */
    public static function reportStatus(Report $report): array
    {
        return match (true) {
            $report->sent_to_donor_on !== null                          => ['sent', 'Sent to donor', 'ok'],
            $report->status === 'approved'                              => ['ready', 'Ready to send', 'ok'],
            in_array($report->status, ['submitted', 'under_review'], true) => ['gmureview', 'With GMU review', 'review'],
            $report->status === 'rejected'                              => ['revision', 'Revision requested', 'warn'],
            $report->due_date !== null && Days::isPast($report->due_date) => ['overdue', 'Overdue', 'danger'],
            filled($report->file_path)                                  => ['draft', 'Draft', 'neutral'],
            default                                                     => ['notstarted', 'Not started', 'neutral'],
        };
    }

    /** "Technical", "Financial", "Technical and financial". */
    public static function reportType(?string $type): string
    {
        return ['technical' => 'Technical', 'financial' => 'Financial', 'combined' => 'Technical and financial'][$type] ?? ucfirst((string) $type);
    }

    /** "Jul 2025 to Jun 2026"; "Jul to Sep 2026" inside one year. */
    public static function months(?CarbonInterface $start, ?CarbonInterface $end): string
    {
        if (! $start || ! $end) {
            return $start ? $start->format('M Y') : ($end ? 'to ' . $end->format('M Y') : '—');
        }

        return ($start->year === $end->year ? $start->format('M') : $start->format('M Y')) . ' to ' . $end->format('M Y');
    }

    /** Document categories in plain words, in the order the repository lists them. */
    public const DOCUMENT_CATEGORIES = [
        'contract' => 'Contracts', 'report' => 'Reports', 'audit' => 'Audit', 'policy' => 'Policies',
        'sop' => 'Procedures', 'template' => 'Templates', 'other' => 'Other',
    ];

    /** "PDF · 2.4 MB". */
    public static function fileKind(?string $name, ?int $bytes = null): string
    {
        $ext = strtoupper(pathinfo((string) $name, PATHINFO_EXTENSION));
        $kind = ['DOC' => 'Word', 'DOCX' => 'Word', 'XLS' => 'Excel', 'XLSX' => 'Excel', 'PPT' => 'PowerPoint', 'PPTX' => 'PowerPoint', 'JPG' => 'Image', 'JPEG' => 'Image', 'PNG' => 'Image', 'TXT' => 'Text', 'ZIP' => 'Zip'][$ext] ?? $ext;
        $size = match (true) {
            ! $bytes => null,
            $bytes >= 1048576 => round($bytes / 1048576, 1) . ' MB',
            default => max(1, (int) round($bytes / 1024)) . ' KB',
        };

        return collect([$kind ?: null, $size])->filter()->implode(' · ');
    }

    /** Donor types in plain words, and the tabs that group them. */
    public const DONOR_TYPES = [
        'foundation' => 'Foundation', 'government' => 'Government', 'bilateral' => 'Bilateral agency',
        'multilateral' => 'Multilateral', 'private' => 'Private sector', 'other' => 'Other',
    ];

    public const DONOR_GROUPS = [
        'foundation'   => ['Foundations and charities', ['foundation']],
        'government'   => ['Government', ['government', 'bilateral']],
        'partnership'  => ['Multilateral and partnerships', ['multilateral']],
        'other'        => ['Private and other', ['private', 'other']],
    ];

    /** Donor guidance types in plain words, and the tabs that group them. */
    public const POLICY_TYPES = [
        'compliance_policy' => 'Policy', 'grant_guidelines' => 'Guidance', 'reporting_template' => 'Reporting template',
        'budget_template' => 'Budget template', 'other' => 'Other',
    ];

    public const POLICY_GROUPS = [
        'policy'   => ['Policies', ['compliance_policy']],
        'guidance' => ['Guidance', ['grant_guidelines']],
        'template' => ['Templates', ['reporting_template', 'budget_template']],
        'other'    => ['Other', ['other']],
    ];

    /** Proposal library categories, short, for tabs and tables. */
    public const LIBRARY_CATEGORIES = [
        'institutional_background' => 'Institution', 'capabilities_statement' => 'Capabilities', 'facilities_equipment' => 'Facilities',
        'data_management' => 'Data', 'ethical_framework' => 'Ethics', 'budget_justification' => 'Budget', 'cv_biosketch' => 'CVs', 'other' => 'Other',
    ];

    /** "NIH, Wellcome, EDCTP" from however the list was typed; "All funders" when empty. */
    public static function funders(?string $list): string
    {
        $names = array_filter(array_map('trim', explode(',', (string) $list)));

        return $names ? implode(', ', $names) : 'All funders';
    }

    /** Where a call came from, in plain words. */
    public static function origin(?string $type): string
    {
        return $type === 'researcher_initiated' ? 'Shared by staff' : 'Posted by GMU';
    }
}
