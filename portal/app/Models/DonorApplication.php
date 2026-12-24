<?php

namespace App\Models;

use App\Support\Days;
use App\Support\DonorTime;
use App\Traits\LogsActivity;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * One application from NIMR to a donor, from "I'm applying" to the donor's own site. Its status is
 * changed only by App\Services\DonorFunding\Applying.
 */
class DonorApplication extends Model
{
    use LogsActivity;

    public const TEAM = 'team', DRAFT = 'draft', GMU = 'with_gmu', REVIEWING = 'reviewing', ANSWERING = 'answering',
        CHECKING = 'checking', DRCP = 'with_drcp', DG = 'with_dg', APPROVED = 'approved', READY = 'ready', APPLIED = 'applied',
        PART = 'part', PART_CHECK = 'part_check', CLOSED = 'closed';

    /** Status => [its words, pill tone, step on the lead's band]. */
    public const LOOK = [
        self::TEAM       => ['Choosing the team', 'neutral', 0],
        self::DRAFT      => ['Writing the draft', 'neutral', 1],
        self::GMU        => ['With GMU', 'review', 2],
        self::REVIEWING  => ['With the reviewers', 'review', 2],
        self::ANSWERING  => ['Answering the comments', 'neutral', 2],
        self::CHECKING   => ['With GMU', 'review', 2],
        self::DRCP       => ['With the DRCP', 'review', 3],
        self::DG         => ['With the Director General', 'review', 3],
        self::APPROVED   => ['Approved', 'ok', 3],
        self::READY      => ['Ready to apply', 'ok', 4],
        self::APPLIED    => ['Sent to the donor', 'ok', 4],
        self::PART       => ['Preparing NIMR’s part', 'neutral', 0],
        self::PART_CHECK => ['GMU is checking it', 'review', 1],
        self::CLOSED     => ['Closed', 'neutral', 0],
    ];

    public const STEPS = ['Team', 'Draft', 'Reviews', 'Approval', 'You apply'];

    public const PART_STEPS = ['NIMR’s part', 'GMU checks it', 'Your consortium applies'];

    /** What the donor asks for, by route: kind => name. */
    public const FILES = ['proposal' => 'Proposal', 'budget' => 'Budget', 'cvs' => 'CVs of the team'];

    public const PART_FILES = ['work' => 'What NIMR will do', 'nimr_budget' => 'NIMR’s budget'];

    protected $guarded = ['id'];

    protected $casts = [
        'started_on' => 'date', 'closes_on' => 'date', 'due_on' => 'date', 'amount' => 'decimal:2',
        'needs_lead_at' => 'datetime', 'lead_unchecked_at' => 'datetime', 'comments_sent_at' => 'datetime', 'answered_at' => 'datetime',
        'sent_up_at' => 'datetime', 'drcp_at' => 'datetime', 'dg_at' => 'datetime', 'ready_at' => 'datetime', 'applied_at' => 'datetime',
    ];

    /** A consortium is private to GMU, so the audit register does not name it. */
    public function auditLabel(): string { return 'Donor application: ' . ($this->isConsortium() ? $this->reference() : $this->name()); }

    protected function auditableFields(): array { return ['status', 'lead_id', 'amount', 'currency', 'years', 'due_on', 'returns']; }

    public function call() { return $this->belongsTo(FundingCall::class, 'funding_call_id'); }
    public function lead() { return $this->belongsTo(User::class, 'lead_id'); }
    public function nextLead() { return $this->belongsTo(User::class, 'next_lead_id'); }
    public function people() { return $this->hasMany(DonorPerson::class); }
    public function request() { return $this->hasOne(DonorRequest::class); }
    public function files() { return $this->hasMany(DonorFile::class); }
    public function reviews() { return $this->hasMany(DonorReview::class); }

    public function name(): string { return $this->title ?: $this->call_title; }

    public function reference(): string { return 'DA-' . $this->started_on->year . '-' . str_pad((string) $this->id, 3, '0', STR_PAD_LEFT); }

    public function isConsortium(): bool { return $this->route === 'consortium'; }

    public function isRunning(): bool { return ! in_array($this->status, [self::APPLIED, self::CLOSED], true); }

    public function steps(): array { return $this->isConsortium() ? self::PART_STEPS : self::STEPS; }

    public function step(): int
    {
        return $this->isConsortium() && in_array($this->status, [self::READY, self::APPLIED], true) ? 2 : self::LOOK[$this->status][2];
    }

    public function statusLabel(): string { return self::LOOK[$this->status][0]; }

    public function statusTone(): string { return self::LOOK[$this->status][1]; }

    public function scopeRunning($query) { return $query->whereNotIn('status', [self::APPLIED, self::CLOSED]); }

    /** The donor's closing date: the call's own, so a date GMU corrects moves every step. */
    public function closes(): CarbonInterface { return $this->call?->deadline ?? $this->closes_on; }

    public function time(): DonorTime { return DonorTime::between($this->started_on, $this->closes()); }

    public function isLate(): bool { return $this->isRunning() && $this->due_on && Days::isPast($this->due_on); }

    // ── People ──────────────────────────────────────────────────────────────

    /** Everyone who agreed to be on it, besides the lead. */
    public function team(): Collection { return $this->people->where('state', 'on')->values(); }

    /** Whether they work on it: the lead, or someone who agreed to join. */
    public function includes(User $user): bool
    {
        return $this->lead_id === $user->id || $this->people->where('state', 'on')->contains('user_id', $user->id);
    }

    /** Whether they may not judge it: they work on it, or were asked to. */
    public function involves(User $user): bool
    {
        return $this->includes($user) || $this->next_lead_id === $user->id || $this->people->whereIn('state', ['asked', 'offered', 'suggested'])->contains('user_id', $user->id);
    }

    /** Offers waiting for the lead: to this team, to its call before any team took them, and people GMU suggests. */
    public function offers(): Collection
    {
        return DonorPerson::with('user')->whereIn('state', ['offered', 'suggested'])
            ->where(fn ($q) => $q->where('donor_application_id', $this->id)
                ->when($this->funding_call_id, fn ($q) => $q->orWhere(fn ($q) => $q->whereNull('donor_application_id')->where('funding_call_id', $this->funding_call_id))))
            ->oldest('id')->get();
    }

    // ── Documents ───────────────────────────────────────────────────────────

    public function kinds(): array { return $this->isConsortium() ? self::PART_FILES : self::FILES; }

    public function file(string $kind): ?DonorFile { return $this->files->where('kind', $kind)->sortByDesc('version')->first(); }

    /** What still stops the draft (or NIMR's part) from going to GMU, in words. */
    public function missing(): array
    {
        $gaps = collect($this->kinds())->reject(fn ($name, $kind) => $this->file($kind) !== null)
            ->map(fn ($name, $kind) => match ($kind) { 'cvs' => 'the CVs of the team', 'work' => 'what NIMR will do', 'nimr_budget' => 'NIMR’s budget', default => 'the ' . $kind })->values();

        return $gaps->concat($this->isConsortium() || ($this->title && $this->amount && $this->years) ? [] : ['the title, the amount and the length'])->all();
    }

    // ── Reviews ─────────────────────────────────────────────────────────────

    /** The reviewers who still have it, or sent their comments. */
    public function reviewers(): Collection { return $this->reviews->whereNull('left_at')->values(); }

    public function comments(): Collection
    {
        return $this->reviewers()->whereNotNull('sent_at')->sortByDesc('kind')->flatMap(fn (DonorReview $r) => $r->comments->sortBy('position')->each->setRelation('review', $r))->values();
    }

    /** Both have sent their comments: GMU can pass them on. */
    public function allCommented(): bool
    {
        return $this->reviewers()->count() >= 2 && $this->reviewers()->every(fn (DonorReview $r) => $r->sent_at !== null);
    }
}
