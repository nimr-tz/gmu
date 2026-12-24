<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A call the finder found (plan of 14 Dec 2026). It never reaches staff by itself: GMU checks
 * every key fact against the funder's page (checks), and only then can it be posted; or it is dismissed.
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
        'what_it_funds', 'why_it_fits', 'theme', 'facts', 'checks', 'sources', 'status', 'funding_call_id', 'dismiss_reason',
        'decided_by', 'decided_at',
    ];

    protected $casts = [
        'opens'        => 'date',
        'deadline'     => 'date',
        'loi_deadline' => 'date',
        'amount'       => 'decimal:2',
        'facts'        => 'array',
        'checks'       => 'array',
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

    /** Facts the portal could not find on the funder's page by itself. GMU checks every fact, and these with more care. */
    public function toCheck(): array
    {
        return array_keys(array_filter($this->facts ?? [], fn ($f) => ! ($f['confirmed'] ?? false)));
    }

    /** One fact as the page shows it; one the search never recorded counts as not stated. */
    public function fact(string $name): array
    {
        return ($this->facts[$name] ?? []) + ['value' => $this->valueOf($name),
            'quote' => '', 'confirmed' => false, 'why' => null];
    }

    /** A fact in words, from what the call holds now. */
    private function valueOf(string $name): string
    {
        return match ($name) {
            'link'            => (string) parse_url((string) $this->link, PHP_URL_HOST),
            'deadline'        => $this->deadline->format('j M Y'),
            'amount'          => $this->amount !== null ? trim($this->currency . ' ' . number_format((float) $this->amount)) : 'Not stated',
            'per_institution' => match ($this->per_institution) { 'limited' => ($this->per_institution_count ?: 1) . ' per institution', 'no_limit' => 'No limit', default => 'Not stated' },
            'stages'          => match ($this->stages) { 'letter_of_intent_first' => 'Letter of intent first' . ($this->loi_deadline ? ', by ' . $this->loi_deadline->format('j M Y') : ''), 'one' => 'One stage', default => 'Not stated' },
            'eligibility'     => $this->eligibility ?: 'Not stated',
        };
    }

    /** Who checked this fact on the funder's page and when, or null. */
    public function checked(string $fact): ?array
    {
        return $this->checks[$fact] ?? null;
    }

    /** The facts GMU has not checked yet, in order. Until there are none, the call cannot be posted. */
    public function leftToCheck(): array
    {
        return array_values(array_diff(array_keys(self::FACTS), array_keys($this->checks ?? [])));
    }

    public function ready(): bool
    {
        return $this->leftToCheck() === [];
    }

    /**
     * GMU checked a fact on the funder's page. $values are the columns as GMU leaves them; a value
     * that changed is kept with what the search had said. A different page undoes the other checks.
     */
    public function check(string $fact, array $values, User $by): void
    {
        $before = $this->fact($fact);
        $old = $this->valueOf($fact) . ' ' . $this->link;
        $this->fill($values);
        $checks = $fact === 'link' && self::normalise($this->getOriginal('link')) !== self::normalise($this->link) ? [] : ($this->checks ?? []);
        if ($old !== $this->valueOf($fact) . ' ' . $this->link) {
            $this->facts = [$fact => ['value' => $this->valueOf($fact), 'quote' => '', 'confirmed' => false, 'why' => null, 'was' => $before['was'] ?? $before['value']]] + ($this->facts ?? []);
        }
        $this->checks = [$fact => ['by' => $by->id, 'name' => $by->name, 'at' => now()->toDateTimeString()]] + $checks;
        $this->save();
    }

    /** The funder's page gave no value for this fact, as far as the search could see: something to look for, not a doubt. */
    public function lacks(string $fact): bool
    {
        return $this->fact($fact)['value'] === 'Not stated';
    }

    /** What the posted call says about itself, for GMU to correct. */
    public function description(): string
    {
        return collect([$this->what_it_funds, $this->loi_deadline ? 'A first stage comes before the full application, by ' . $this->loi_deadline->format('j M Y') . '.' : null])->filter()->implode("\n\n");
    }

    /** Who may apply, with the limit for each institution when there is one. */
    public function whoCanApply(): string
    {
        return collect([$this->eligibility, $this->per_institution === 'limited' ? 'Limit per institution: ' . ($this->per_institution_count ?: 1) . '.' : null])->filter()->implode(' ');
    }

    /** The call's currency when the portal can hold it; otherwise GMU converts the amount. */
    public function heldCurrency(): ?string
    {
        return in_array($this->currency, \App\Support\Money::supported(), true) ? $this->currency : null;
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
