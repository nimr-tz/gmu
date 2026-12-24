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
        'solicitation_number', 'link', 'estimated_budget', 'currency', 'open_date', 'deadline',
        'initiation_type', 'status', 'call_document',
        'exchange_rate', 'base_estimated_budget', 'applications_allowed',
    ];

    /** Indicative budget => reporting-currency equivalent (finding M3). */
    protected array $baseCurrencyMap = ['estimated_budget' => 'base_estimated_budget'];

    protected $casts = [
        'deadline' => 'date',
        'open_date' => 'date',
        'estimated_budget' => 'decimal:2',
        'base_estimated_budget' => 'decimal:2',
        'leads_invited_at' => 'datetime',
        'leads_to_drcp_at' => 'datetime',
    ];

    public function donor() { return $this->belongsTo(Donor::class); }
    public function postedBy() { return $this->belongsTo(User::class, 'posted_by'); }
    public function interests() { return $this->hasMany(CallInterest::class); }
    public function applications() { return $this->hasMany(DonorApplication::class); }

    /** Those leading an application to it now; a consortium is only GMU's to know. */
    public function leads() { return $this->applications()->where('route', 'lead')->where('status', '!=', DonorApplication::CLOSED); }

    /** More people want to lead than the donor accepts from NIMR. */
    public function hasTooMany(): bool
    {
        return $this->applications_allowed !== null && $this->leads()->count() > $this->applications_allowed;
    }

    public function proposals() { return $this->hasMany(Proposal::class); }

    /** The call's portal reference, "FC-2026-014": the year it was recorded and its number. */
    public function reference(): string
    {
        return 'FC-' . ($this->created_at?->year ?? now()->year) . '-' . str_pad((string) $this->getKey(), 3, '0', STR_PAD_LEFT);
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
