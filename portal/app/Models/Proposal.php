<?php

namespace App\Models;

use App\Traits\LogsActivity;
use App\Models\Concerns\ConvertsToBaseCurrency;
use Illuminate\Database\Eloquent\Model;

class Proposal extends Model
{
    use \Illuminate\Database\Eloquent\SoftDeletes, LogsActivity, ConvertsToBaseCurrency;

    /**
     * The internal review tracks (the owner, 16 Dec 2026): a scientist reviews the science,
     * the finance officer the budget. The legal officer comes in only after the award.
     */
    public const TRACKS = ['technical' => 'Technical review', 'budget' => 'Budget review'];

    public function auditLabel(): string
    {
        return 'Proposal: ' . ($this->title ?? '#' . $this->getKey());
    }

    protected $fillable = [
        'funding_call_id', 'lead_pi_id', 'assigned_officer_id', 'title', 'abstract',
        'initiation_type', 'status', 'target_submission_date', 'submitted_at',
        'outcome_date', 'outcome_notes', 'requested_budget', 'currency',
        'exchange_rate', 'base_requested_budget',
        'review_round', 'ready_for_review_at', 'returned_at', 'sent_to_drcp_at',
        'team_note', 'team_note_by', 'team_note_at', 'forward_draft', 'forward_draft_by',
        'draft_late_told_at', 'sent_to_pi_at', 'sent_to_pi_by',
        'stage', 'gmu_checked_at', 'gmu_checked_by', 'loi_sent_at', 'loi_outcome', 'loi_outcome_at',
    ];

    /** Requested amount => reporting-currency equivalent (finding M3). */
    protected array $baseCurrencyMap = ['requested_budget' => 'base_requested_budget'];

    protected $casts = [
        'target_submission_date' => 'date',
        'submitted_at' => 'date',
        'outcome_date' => 'date',
        'requested_budget' => 'decimal:2',
        'base_requested_budget' => 'decimal:2',
        'review_round' => 'integer',
        'ready_for_review_at' => 'datetime',
        'returned_at' => 'datetime',
        'sent_to_drcp_at' => 'datetime',
        'team_note_at' => 'datetime',
        'draft_late_told_at' => 'datetime',
        'sent_to_pi_at' => 'datetime',
        'gmu_checked_at' => 'datetime',
        'loi_sent_at' => 'datetime',
        'loi_outcome_at' => 'datetime',
    ];

    public function fundingCall() { return $this->belongsTo(FundingCall::class); }
    public function leadPi() { return $this->belongsTo(User::class, 'lead_pi_id'); }
    public function assignedOfficer() { return $this->belongsTo(User::class, 'assigned_officer_id'); }
    public function teamMembers() { return $this->hasMany(ProposalTeamMember::class); }
    public function reviews() { return $this->hasMany(ProposalReview::class); }
    public function documents() { return $this->hasMany(ProposalDocument::class); }
    public function award() { return $this->hasOne(Award::class); }
    public function approvals() { return $this->hasMany(ProposalApproval::class); }
    public function reviewEntries() { return $this->hasMany(ProposalReviewEntry::class); }
    public function forwards() { return $this->hasMany(ProposalForward::class); }
    public function sentToPiBy() { return $this->belongsTo(User::class, 'sent_to_pi_by'); }

    /**
     * The Director General has approved it: what goes to the donor is what the DG approved
     * (the owner, 16 Dec 2026). Only the signed letter of support can still be added, until
     * it is sent to the PI.
     */
    public function isFrozen(): bool
    {
        return $this->status === 'approved' && ($this->hasApprovalAt('dg') || $this->gmu_checked_at !== null);
    }

    /** At the letter of intent, the first of the donor's two stages. */
    public function atLetterOfIntent(): bool
    {
        return $this->stage === 'loi';
    }

    /**
     * The coordinator's check is all it needs: a letter of intent, or NIMR's share in
     * another institution's bid. No reviews, DRCP or DG (the owner, 16 Dec 2026).
     */
    public function checkedByGmuOnly(): bool
    {
        return $this->atLetterOfIntent() || (bool) $this->fundingCall?->isPartner();
    }

    /** The latest version of each document, an outside member's papers each counted apart. */
    public function finalDocuments()
    {
        $documents = $this->relationLoaded('documents') ? $this->documents : $this->documents()->get();

        return $documents->sortByDesc('version')
            ->unique(fn ($d) => $d->document_type . '|' . $d->proposal_team_member_id)
            ->sortBy('id')->values();
    }
    public function teamNoteBy() { return $this->belongsTo(User::class, 'team_note_by'); }
    public function forwardDraftBy() { return $this->belongsTo(User::class, 'forward_draft_by'); }

    /**
     * The stages GMU may set by hand from here. The steps up to the Director General's
     * approval are buttons on the proposal page, never this list; by hand, GMU only
     * withdraws a proposal, records it sent to the donor, and records the donor's answer.
     *
     * @return array<int, string>
     */
    public function stageChoices(): array
    {
        return match ($this->status) {
            'approved'  => $this->awaitingApprovalAt() === null ? ['approved', 'submitted', 'withdrawn'] : ['approved', 'withdrawn'],
            'submitted' => ['submitted', 'awarded', 'declined', 'withdrawn'],
            'awarded', 'declined', 'withdrawn' => [$this->status],
            default     => [$this->status, 'withdrawn'],
        };
    }

    /** The team is writing: the PI may edit, upload and change the team. */
    public function isWithTeam(): bool
    {
        return in_array($this->status, ['concept', 'under_development'], true) && $this->ready_for_review_at === null;
    }

    /**
     * It waits on the GMU coordinator: the PI said it is ready, or the DRCP or the DG
     * returned it and the coordinator has not yet forwarded their comments.
     */
    public function isWithGmu(): bool
    {
        return in_array($this->status, ['concept', 'under_development'], true) && $this->ready_for_review_at !== null;
    }

    /** Reviews and returns the coordinator has not forwarded yet. */
    public function unforwardedEntries()
    {
        return $this->reviewEntries()->whereNull('proposal_forward_id');
    }

    /**
     * The call's junior-member rule for this team: whether one is required, the years
     * that count as junior, and the team members who qualify. A member qualifies with
     * fewer years at NIMR than the call's limit; the lead PI is not counted.
     *
     * @return array{required:bool, years:?int, juniors:\Illuminate\Support\Collection, met:bool}
     */
    public function juniorRule(): array
    {
        $years = $this->fundingCall?->junior_max_years;
        $members = $this->relationLoaded('teamMembers') ? $this->teamMembers : $this->teamMembers()->with('user')->get();
        $juniors = $years ? $members->filter(fn ($m) => $m->user?->withinServiceLimit($years) === true)->values() : collect();

        return ['required' => (bool) $years, 'years' => $years, 'juniors' => $juniors, 'met' => ! $years || $juniors->isNotEmpty()];
    }

    /**
     * The documents the call's donor asks for, each with whether the team has uploaded one
     * (the owner, 16 Dec 2026). Papers of outside members don't count towards the list.
     *
     * @return array<string, array{0: string, 1: bool}>  type => [plain name, uploaded]
     */
    public function checklist(): array
    {
        $have = ($this->relationLoaded('documents') ? $this->documents : $this->documents()->get())
            ->whereNull('proposal_team_member_id')->pluck('document_type')->unique();

        // At the letter of intent, the letter is all the donor asks for.
        $required = $this->atLetterOfIntent() ? ['letter_of_intent' => 'Letter of intent'] : ($this->fundingCall?->requiredDocuments() ?? []);

        return collect($required)
            ->map(fn (string $label, string $type) => [$label, $have->contains($type)])->all();
    }

    /**
     * What is still missing before the PI can send it to GMU, in plain words (empty when
     * nothing is). A call with no list needs at least one document.
     *
     * @return array<int, string>
     */
    public function missingForGmu(): array
    {
        $checklist = $this->checklist();
        if ($checklist === []) {
            return $this->documents()->exists() ? [] : ['the proposal'];
        }

        return collect($checklist)->reject(fn ($row) => $row[1])->map(fn ($row) => $row[0])->values()->all();
    }

    /** The first draft is past the call's date for it and the team still has it. */
    public function draftIsLate(): bool
    {
        // On a two-stage call the date is for the letter of intent, not the full proposal after it.
        if ($this->fundingCall?->hasLetterOfIntent() && ! $this->atLetterOfIntent()) {
            return false;
        }
        $due = $this->fundingCall?->draft_due;

        return $due !== null && $this->isWithTeam() && (int) $this->review_round === 0
            && now()->gt($due->copy()->endOfDay());
    }

    /** The proposal's portal reference, "PR-2026-031": the year it was registered and its number. */
    public function reference(): string
    {
        return 'PR-' . ($this->created_at?->year ?? now()->year) . '-' . str_pad((string) $this->getKey(), 3, '0', STR_PAD_LEFT);
    }

    /** Has this level signed off? (finding M9) */
    public function hasApprovalAt(string $level): bool
    {
        return $this->approvals
            ->where('level', $level)
            ->where('status', 'approved')
            ->isNotEmpty();
    }

    /** Fully cleared institutionally and ready to go to the donor. */
    public function isClearedForSubmission(): bool
    {
        return $this->hasApprovalAt('drcp') && $this->hasApprovalAt('dg');
    }

    /** Which sign-off the proposal is waiting on, if any. */
    public function awaitingApprovalAt(): ?string
    {
        if ($this->gmu_checked_at !== null || ! $this->isReviewComplete()) {
            return null;
        }

        if (! $this->hasApprovalAt('drcp')) {
            return 'drcp';
        }

        return $this->hasApprovalAt('dg') ? null : 'dg';
    }

    /**
     * Statuses that mean the donor has ruled on the proposal.
     *
     * Finding M1: the success rate was computed from the internal "approved"
     * status, which only means cleared for submission. A funded proposal moves
     * to "awarded", so every success was excluded from both sides of the ratio.
     */
    public const DECIDED_STATUSES = ['awarded', 'declined'];

    /** Proposals the donor has ruled on, one way or the other. */
    public function scopeDecided($query)
    {
        return $query->whereIn('status', self::DECIDED_STATUSES);
    }

    /** Proposals that won funding. */
    public function scopeFunded($query)
    {
        return $query->where('status', 'awarded');
    }

    /** Proposals that have gone out to the donor, whatever happened next. */
    public function scopeSubmitted($query)
    {
        return $query->whereIn('status', ['submitted', 'awarded', 'declined']);
    }

    public function isReviewComplete(): bool
    {
        $tracks = array_keys(self::TRACKS);
        $supported = $this->relationLoaded('reviews')
            ? $this->reviews->whereIn('review_type', $tracks)->where('status', 'approved')->count()
            : $this->reviews()->whereIn('review_type', $tracks)->where('status', 'approved')->count();

        return $supported === count($tracks);
    }

    /** The review tracks, technical then budget (no compliance before the award). */
    public function trackReviews()
    {
        $reviews = $this->relationLoaded('reviews') ? $this->reviews : $this->reviews()->with('reviewer')->get();

        return collect(array_keys(self::TRACKS))->map(fn ($t) => $reviews->firstWhere('review_type', $t))->filter()->values();
    }

    /** The track this person is named to review, if any. */
    public function trackFor(User $user): ?ProposalReview
    {
        return $this->reviews()->whereIn('review_type', array_keys(self::TRACKS))->where('reviewer_id', $user->id)->first();
    }
}
