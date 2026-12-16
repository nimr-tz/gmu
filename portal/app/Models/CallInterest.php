<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;

/**
 * Someone's interest in a donor call (the owner, 16 Dec 2026): they would lead it as PI
 * or join a team, with what they would bring. The coordinator picks PIs only from those
 * who would lead; when more want to lead than the call allows, her reason is kept here
 * for GMU, the DRCP, the DG and the audit register, never shown to staff.
 */
class CallInterest extends Model
{
    use LogsActivity;

    /** What a team member can bring: key => plain words. */
    public const CONTRIBUTIONS = [
        'data'       => 'Data or samples',
        'lab'        => 'Laboratory work',
        'field'      => 'Field work',
        'statistics' => 'Statistics and analysis',
        'finance'    => 'Budget and finance',
        'writing'    => 'Writing',
    ];

    public const CAPACITIES = ['lead' => 'Lead it as PI', 'join' => 'Join a team'];

    protected $fillable = [
        'funding_call_id', 'user_id', 'motivation', 'relevant_experience',
        'status', 'gmu_notes', 'decided_at', 'decided_by',
        'capacity', 'contributions', 'pick_reason',
    ];

    protected $casts = ['decided_at' => 'datetime', 'contributions' => 'array'];

    public function auditLabel(): string
    {
        return 'Interest: ' . ($this->user?->name ?? '#' . $this->user_id) . ' in call #' . $this->funding_call_id;
    }

    public function fundingCall() { return $this->belongsTo(FundingCall::class); }
    public function user() { return $this->belongsTo(User::class); }
    public function decidedBy() { return $this->belongsTo(User::class, 'decided_by'); }

    public function wouldLead(): bool
    {
        return $this->capacity !== 'join';
    }

    /** "Laboratory work, Field work": what a team joiner said they would bring. */
    public function bringsText(): string
    {
        return collect($this->contributions ?? [])->map(fn ($key) => self::CONTRIBUTIONS[$key] ?? null)->filter()->implode(', ');
    }
}
