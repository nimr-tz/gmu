<?php

namespace App\Models;

use App\Support\Days;
use App\Traits\LogsActivity;
use App\Models\Concerns\ConvertsToBaseCurrency;
use Illuminate\Database\Eloquent\Model;

class FundingCall extends Model
{
    use \Illuminate\Database\Eloquent\SoftDeletes, LogsActivity, ConvertsToBaseCurrency;

    public function auditLabel(): string
    {
        return 'Call: ' . ($this->title ?? '#' . $this->getKey());
    }

    protected $fillable = [
        'title', 'donor_id', 'posted_by', 'description', 'theme', 'eligibility',
        'solicitation_number', 'estimated_budget', 'currency', 'open_date', 'deadline',
        'initiation_type', 'status', 'call_document',
        'exchange_rate', 'base_estimated_budget',
        'proposals_allowed', 'junior_max_years',
        'interest_deadline', 'team_due', 'draft_due', 'review_due', 'drcp_due', 'dg_due',
        'announced_at', 'interest_reminded_days', 'required_documents',
    ];

    /** Indicative budget => reporting-currency equivalent (finding M3). */
    protected array $baseCurrencyMap = ['estimated_budget' => 'base_estimated_budget'];

    protected $casts = [
        'deadline' => 'date',
        'open_date' => 'date',
        'estimated_budget' => 'decimal:2',
        'base_estimated_budget' => 'decimal:2',
        'proposals_allowed' => 'integer',
        'junior_max_years' => 'integer',
        'interest_deadline' => 'date',
        'team_due' => 'date',
        'draft_due' => 'date',
        'review_due' => 'date',
        'drcp_due' => 'date',
        'dg_due' => 'date',
        'announced_at' => 'datetime',
        'interest_reminded_days' => 'integer',
        'required_documents' => 'array',
    ];

    public function donor() { return $this->belongsTo(Donor::class); }
    public function postedBy() { return $this->belongsTo(User::class, 'posted_by'); }
    public function interests() { return $this->hasMany(CallInterest::class); }
    public function proposals() { return $this->hasMany(Proposal::class); }

    /** The call's portal reference, "FC-2026-014": the year it was recorded and its number. */
    public function reference(): string
    {
        return 'FC-' . ($this->created_at?->year ?? now()->year) . '-' . str_pad((string) $this->getKey(), 3, '0', STR_PAD_LEFT);
    }

    /** How many more PIs the coordinator may select: one proposal each, up to the call's number. */
    public function placesLeft(): int
    {
        return max(0, (int) ($this->proposals_allowed ?: 1) - $this->interests()->where('status', 'selected')->count());
    }

    /**
     * Staff can see it: open, and its opening date has come. A call posted with a later
     * opening date is held until then (the owner, 15 Dec 2026).
     */
    public function isLive(): bool
    {
        return $this->status === 'open' && ($this->open_date === null || ! $this->open_date->isFuture());
    }

    /** Staff can still say they are interested: live, and to the end of the interest deadline in Dar es Salaam. */
    public function interestOpen(): bool
    {
        return $this->isLive() && ($this->interest_deadline === null || now()->lte($this->interest_deadline->copy()->endOfDay()));
    }

    /** People who said they would lead it as PI and are still waiting on the coordinator. */
    public function pendingLeads()
    {
        return $this->interests()->where('status', 'pending')->where('capacity', 'lead');
    }

    /**
     * The target date of every step, in order, ending with the donor's deadline.
     *
     * @return array<string, array{0: string, 1: ?\Illuminate\Support\Carbon}>
     */
    public function stepDates(): array
    {
        $steps = [];
        foreach (\App\Support\CallDates::STEPS as $field => [$label]) {
            $steps[$field] = [$label, $this->{$field}];
        }

        return $steps + ['deadline' => ["Donor's deadline", $this->deadline]];
    }

    /** The documents the donor asks for, which every proposal on the call must have before it goes to GMU. */
    public const DEFAULT_REQUIRED_DOCUMENTS = ['full_proposal', 'budget'];

    /** @return array<string, string> type => plain name */
    public function requiredDocuments(): array
    {
        $types = \App\Http\Controllers\ProposalDocumentsController::TYPES;

        return collect($this->required_documents ?? [])->mapWithKeys(fn ($t) => isset($types[$t]) ? [$t => $types[$t]] : [])->all();
    }

    public function getDaysUntilDeadlineAttribute(): int
    {
        return Days::until($this->deadline);
    }

    public function isClosingSoon(): bool
    {
        return $this->days_until_deadline <= 30 && $this->days_until_deadline >= 0;
    }
}
