<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A call the finder found (plan of 14 Dec 2026). It never reaches staff by itself: GMU checks
 * the facts marked "Check" against the funder's own words, then posts it or dismisses it.
 */
class FoundCall extends Model
{
    /** The key facts, in the order the brief shows them. */
    public const FACTS = [
        'link'            => 'Call page',
        'deadline'        => 'Deadline',
        'amount'          => 'Award',
        'per_institution' => 'Per institution',
        'stages'          => 'Stages',
        'eligibility'     => 'Can NIMR apply?',
    ];

    protected $fillable = [
        'finder_run_id', 'title', 'funder', 'donor_id', 'link', 'reference', 'opens', 'deadline', 'amount', 'currency',
        'per_institution', 'per_institution_count', 'stages', 'loi_deadline', 'can_nimr_apply', 'eligibility',
        'what_it_funds', 'why_it_fits', 'theme', 'facts', 'sources', 'status', 'funding_call_id', 'dismiss_reason',
        'decided_by', 'decided_at',
    ];

    protected $casts = [
        'opens'        => 'date',
        'deadline'     => 'date',
        'loi_deadline' => 'date',
        'amount'       => 'decimal:2',
        'facts'        => 'array',
        'sources'      => 'array',
        'decided_at'   => 'datetime',
    ];

    /** The date to act by: the first stage's when there is one, since missing it closes the call. */
    public function firstDeadline(): \Illuminate\Support\Carbon
    {
        return $this->loi_deadline ?? $this->deadline;
    }

    /** Waiting for GMU, and still open: one past its first deadline drops off. */
    public function scopeWaiting(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->where('status', 'new')->whereDate('deadline', '>=', today())
            ->where(fn ($q) => $q->whereNull('loi_deadline')->orWhereDate('loi_deadline', '>=', today()));
    }

    /**
     * A link reduced to what identifies the page, so the same call is known again:
     * no scheme, no "www.", no fragment, no trailing slash, lower-case host.
     */
    public static function normalise(?string $link): string
    {
        $link = trim((string) $link);
        if ($link === '') {
            return '';
        }
        $parts = parse_url(str_contains($link, '://') ? $link : 'https://' . $link) ?: [];

        return preg_replace('/^www\./', '', strtolower($parts['host'] ?? '')) . rtrim($parts['path'] ?? '', '/')
            . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }

    public function run() { return $this->belongsTo(FinderRun::class, 'finder_run_id'); }
    public function donor() { return $this->belongsTo(Donor::class); }
    public function fundingCall() { return $this->belongsTo(FundingCall::class); }
    public function decidedBy() { return $this->belongsTo(User::class, 'decided_by'); }

    /** Facts whose proof does not show the value: GMU looks at these, and only these. */
    public function toCheck(): array
    {
        return array_keys(array_filter($this->facts ?? [], fn ($f) => ! ($f['confirmed'] ?? false)));
    }

    /** "1 from NIMR", "No limit" or "Not stated": the limit decides how the call runs. */
    public function limitLabel(): string
    {
        return match ($this->per_institution) {
            'limited'  => ($this->per_institution_count ?: 1) . ' from NIMR',
            'no_limit' => 'No limit per institution',
            default    => 'Limit not stated',
        };
    }
}
