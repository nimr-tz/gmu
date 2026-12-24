<?php

namespace App\Models\Seed;

use App\Models\User;
use App\Support\SeedGrant;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class SeedApplication extends Model
{
    use LogsActivity;

    protected $fillable = [
        'title', 'mentor_name', 'mentor_designation', 'mentor_centre', 'mentor_suitability',
        'concept', 'proposal', 'declared_no_prior_large_grant',
    ];

    protected function casts(): array
    {
        return [
            'concept'                       => 'array',
            'proposal'                      => 'array',
            'screening_checks'              => 'array',
            'declared_no_prior_large_grant' => 'boolean',
            'concept_submitted_at'          => 'datetime',
            'proposal_submitted_at'         => 'datetime',
            'screened_at'                   => 'datetime',
            'agreement_issued_at'           => 'datetime',
            'agreement_accepted_at'         => 'datetime',
            'signed_agreement_uploaded_at'  => 'datetime',
            'approved_amount'               => 'integer',
            'development_mark'              => 'float',
            'development_marked_at'         => 'datetime',
            'shortlist_at'                  => 'datetime',
        ];
    }

    /** The status is changed only through the workflow service, and is always worth a line in the audit log. */
    protected function auditableFields(): array
    {
        return ['title', 'status', 'mentor_name', 'screened_at', 'approved_amount', 'agreement_issued_at',
            'agreement_accepted_at', 'signed_agreement_uploaded_at', 'development_mark', 'shortlist_choice'];
    }

    public function auditLabel(): string
    {
        return 'Internal grant ' . $this->reference;
    }

    // ── Relations ───────────────────────────────────────────────────────────

    public function call()
    {
        return $this->belongsTo(SeedCall::class, 'seed_call_id');
    }

    public function pi()
    {
        return $this->belongsTo(User::class, 'pi_id');
    }

    public function budgetItems()
    {
        return $this->hasMany(SeedBudgetItem::class)->orderBy('position');
    }

    public function documents()
    {
        return $this->hasMany(SeedDocument::class);
    }

    public function assignments()
    {
        return $this->hasMany(SeedReviewerAssignment::class)->orderBy('label');
    }

    public function rounds()
    {
        return $this->hasMany(SeedReviewRound::class)->orderBy('number');
    }

    public function approvals()
    {
        return $this->hasMany(SeedApproval::class)->latest('id');
    }

    public function screener()
    {
        return $this->belongsTo(User::class, 'screened_by');
    }

    /** Who in GMU marked applicant development and mentorship on the concept note. */
    public function developmentMarker()
    {
        return $this->belongsTo(User::class, 'development_marked_by');
    }

    /** Who in GMU decided whether the concept note is shortlisted. */
    public function shortlister()
    {
        return $this->belongsTo(User::class, 'shortlist_by');
    }

    /** Every screening GMU recorded, oldest first. The columns above hold only the latest. */
    public function screenings()
    {
        return $this->hasMany(SeedScreening::class)->orderBy('id');
    }

    /** When the concept note was first sent, before any correction GMU asked for. */
    public function firstConceptSubmittedAt(): ?\Illuminate\Support\Carbon
    {
        return $this->screenings->first()?->submitted_at ?? $this->concept_submitted_at;
    }

    /** Where GMU opens it: its page, which opens on the step it is at. */
    public function gmuUrl(): string
    {
        return route('seed.submissions.show', $this);
    }

    // ── Stage and status ────────────────────────────────────────────────────

    /** concept or proposal: which half of the call the application is in. */
    public function stage(): string
    {
        return in_array($this->status, SeedGrant::CONCEPT_STATUSES, true) ? 'concept' : 'proposal';
    }

    public function statusLabel(): string
    {
        return $this->isReturned() ? SeedGrant::RETURNED_LABEL : SeedGrant::statusLabel($this->status);
    }

    public function statusTone(): string
    {
        return $this->isReturned() ? 'warn' : (SeedGrant::STATUS_TONES[$this->status] ?? 'neutral');
    }

    /**
     * GMU's decision on a concept note while only GMU knows it: 'advance' or 'decline', else null.
     * The applicant's pages must never read this; they go by the status, which changes on release.
     */
    public function heldResult(): ?string
    {
        return $this->status === SeedGrant::CONCEPT_REVIEW ? $this->shortlist_choice : null;
    }

    /** GMU returned the concept note at screening with a note, and it waits on the applicant to correct it. */
    public function isReturned(): bool
    {
        return $this->status === SeedGrant::DRAFT && $this->screened_at !== null && filled($this->screening_note);
    }

    public function isEditableByApplicant(): bool
    {
        return in_array($this->status, SeedGrant::APPLICANT_EDITABLE, true) && ! $this->submissionClosed();
    }

    /**
     * The concept note or full proposal can no longer be submitted: its deadline has
     * passed (the end of that day in Dar es Salaam), or the call stopped taking concept
     * notes. The draft is kept but locked. A concept note GMU returned for correction
     * stays open, as Workflow::submitConcept allows. Revision responses are not covered.
     */
    public function submissionClosed(): bool
    {
        return match ($this->status) {
            SeedGrant::DRAFT       => $this->screened_at === null && ! $this->call->acceptingConceptNotes(),
            SeedGrant::SHORTLISTED => ! $this->call->acceptingProposals(),
            default                => false,
        };
    }

    /** Nothing more can happen on it: declined or not recommended, or its submission deadline passed. */
    public function isOver(): bool
    {
        return in_array($this->status, SeedGrant::CLOSED_STATUSES, true) || $this->submissionClosed();
    }

    /** The deadline that closed it, once that day is over; null when GMU closed the call before its date. */
    public function closedDeadline(): ?\Carbon\CarbonInterface
    {
        $deadline = $this->status === SeedGrant::SHORTLISTED ? $this->call->proposal_deadline : $this->call->concept_deadline;

        return $deadline && ! $deadline->copy()->endOfDay()->isFuture() ? $deadline : null;
    }

    /** What closed it, in a line: "The concept note deadline has passed". */
    public function closedHeadline(): string
    {
        if ($this->status === SeedGrant::SHORTLISTED) {
            return 'The full proposal deadline has passed';
        }

        return $this->closedDeadline() ? 'The concept note deadline has passed' : 'This call is no longer taking concept notes';
    }

    /** The full explanation for the applicant: when it closed, that their text is kept, and whom to ask. */
    public function closedExplanation(): string
    {
        $what = $this->status === SeedGrant::SHORTLISTED ? 'full proposal' : 'concept note';
        $deadline = $this->closedDeadline();
        $when = $deadline
            ? 'Submissions closed at the end of ' . $deadline->format('j M Y') . '. '
            : 'GMU closed the call. ';

        return $when . "Your {$what} is kept as you last saved it, but it can no longer be changed or submitted. "
            . 'If you think this is a mistake, contact GMU at ' . config('gmu.contact_email') . '.';
    }

    /** The study length in months: the one in the grant agreement once issued, otherwise the call's current one. */
    public function studyMonths(): ?int
    {
        return $this->agreement_duration_months ?? $this->call?->duration_months;
    }

    /**
     * The places on this concept note's open round that a reviewer has left (said they cannot review it
     * or was withdrawn; before 24 Dec 2026, ran out of time) and nobody has taken yet: slot => the last reviewer who had it.
     */
    public function leftPlaces(): \Illuminate\Support\Collection
    {
        if ($this->status !== SeedGrant::CONCEPT_REVIEW || ! ($round = $this->openRound('concept'))) {
            return collect();
        }
        $slots = $this->stageAssignments('concept');
        $taken = $slots->filter->isActive()->pluck('label');

        return $slots->filter(fn ($a) => $a->removed_at && $a->removed_at >= $round->created_at && ! $taken->contains($a->label))
            ->sortBy('removed_at')->keyBy('label')->sortKeys()->toBase();
    }

    public function isRevising(): bool
    {
        return in_array($this->status, [SeedGrant::CONCEPT_REVISION, SeedGrant::PROPOSAL_REVISION], true);
    }

    /** Index into SeedGrant::TRACK of the step the application is on. */
    public function trackIndex(): int
    {
        foreach (SeedGrant::TRACK as $i => [, , $statuses]) {
            if (in_array($this->status, $statuses, true)) {
                return $i;
            }
        }

        return 0;
    }

    // ── Content ─────────────────────────────────────────────────────────────

    public function sectionText(string $stage, string $key): string
    {
        return (string) (($stage === 'proposal' ? $this->proposal : $this->concept)[$key] ?? '');
    }

    /** The applicant's references for a stage: optional, outside the word and page limits. */
    public function references(string $stage): string
    {
        return $this->sectionText($stage, 'references');
    }

    /** Any other concept-note answer kept in the concept JSON (Section A extras, tick-boxes, declarations). */
    public function conceptField(string $key): mixed
    {
        return ($this->concept ?? [])[$key] ?? null;
    }

    /** The tick-box answer to question 7 or 8 (SeedGrant::CONCEPT_CHOICES). */
    public function choice(string $key): ?string
    {
        $answer = $this->conceptField($key . '_answer');

        return is_string($answer) && $answer !== '' ? $answer : null;
    }

    /** Section E boxes the applicant has ticked. */
    public function declarations(): array
    {
        return array_values(array_intersect(array_keys(SeedGrant::DECLARATIONS), (array) ($this->conceptField('declarations') ?? [])));
    }

    /** "yes", "no" or null: has the applicant held a research grant above USD 10,000 as PI? */
    public function priorLargeGrant(): ?string
    {
        $answer = $this->conceptField('prior_grant');

        return in_array($answer, ['yes', 'no'], true) ? $answer : null;
    }

    public function wordCount(string $stage): int
    {
        $words = 0;
        foreach (array_keys($this->call->form()->sections($stage)) as $key) {
            $words += SeedGrant::wordCount($this->sectionText($stage, $key));
        }

        return $words;
    }

    public function pageEstimate(string $stage): float
    {
        return round($this->wordCount($stage) / SeedGrant::WORDS_PER_PAGE, 1);
    }

    public function budgetLines(string $stage)
    {
        return $this->budgetItems->where('stage', $stage)->values();
    }

    public function budgetTotal(string $stage): int
    {
        return (int) $this->budgetLines($stage)->sum(fn (SeedBudgetItem $i) => $i->total());
    }

    public function budgetByCategory(): array
    {
        $out = array_fill_keys(array_keys(SeedGrant::BUDGET_CATEGORIES), 0);
        foreach ($this->budgetLines('proposal') as $line) {
            $out[$line->category] = ($out[$line->category] ?? 0) + $line->total();
        }

        return $out;
    }

    public function budgetByQuarter(): array
    {
        $lines = $this->budgetLines('proposal');

        return ['Q1' => $lines->sum('q1'), 'Q2' => $lines->sum('q2'), 'Q3' => $lines->sum('q3'), 'Q4' => $lines->sum('q4')];
    }

    /** The amount the application is asking for at its current stage. */
    public function requestedAmount(): int
    {
        $proposal = $this->budgetTotal('proposal');

        return $this->stage() === 'proposal' && $proposal > 0 ? $proposal : $this->budgetTotal('concept');
    }

    // ── Review ──────────────────────────────────────────────────────────────

    public function stageAssignments(?string $stage = null)
    {
        $stage ??= $this->stage();

        return $this->assignments->where('stage', $stage)->values();
    }

    public function activeAssignments(?string $stage = null)
    {
        return $this->stageAssignments($stage)->filter->isActive()->values();
    }

    public function stageRounds(?string $stage = null)
    {
        $stage ??= $this->stage();

        return $this->rounds->where('stage', $stage)->values();
    }

    public function latestRound(?string $stage = null): ?SeedReviewRound
    {
        return $this->stageRounds($stage)->last();
    }

    public function openRound(?string $stage = null): ?SeedReviewRound
    {
        $round = $this->latestRound($stage);

        return $round && $round->isOpen() ? $round : null;
    }

    /**
     * When the concept note's reviewers are due, while it is with them: the later of the two 48-hour
     * clocks still running. Null once both are in, or when no clock runs (the applicant then waits on GMU).
     */
    public function conceptReviewsDue(): ?\Illuminate\Support\Carbon
    {
        $round = $this->status === SeedGrant::CONCEPT_REVIEW ? $this->openRound('concept') : null;

        return $round ? $this->activeAssignments('concept')
            ->filter(fn ($slot) => $slot->due_at && ! $slot->submittedIn($round))
            ->max('due_at') : null;
    }

    /** The round whose reviews the applicant is answering, while a revision is requested. */
    public function roundAwaitingResponse(): ?SeedReviewRound
    {
        $round = $this->latestRound();

        return $this->isRevising() && $round && $round->decision === 'revise' && ! $round->responded_at ? $round : null;
    }

    /**
     * Mean scores of the submitted reviews in the latest round of a stage, keyed by
     * criterion plus 'total', or null if nothing is scored yet. Concept notes reviewed
     * before they were scored (21 Dec 2026) have no total, and count as not scored.
     */
    public function meanScores(string $stage = 'proposal'): ?array
    {
        $round = $this->latestRound($stage);
        $reviews = $round ? $round->reviews->filter(fn (SeedReview $r) => $r->isSubmitted() && $r->total !== null) : collect();

        if ($reviews->isEmpty()) {
            return null;
        }

        $means = [];
        foreach (array_keys($this->call->form()->criteria($stage)) as $key) {
            $means[$key] = round($reviews->avg(fn (SeedReview $r) => $r->score($key) ?? 0), 1);
        }
        $means['total'] = round($reviews->avg('total'), 1);
        $means['count'] = $reviews->count();

        return $means;
    }

    /**
     * A concept note's score for GMU: the reviewers' mean, GMU's own mark for development and
     * mentorship, and what they come to. The total is null until both reviewers have marked it and
     * GMU has too (where the call has that criterion), so no note ranks low for a missing mark.
     *
     * @return array{means:?array, reviewers:?float, count:int, development:?float, total:?float}
     */
    public function conceptScore(): array
    {
        $means = $this->meanScores('concept');
        $count = $means['count'] ?? 0;
        $asked = $this->call->form()->gmuCriterion() !== null;
        $mark  = $asked ? $this->development_mark : null;
        $done  = $count >= \App\Services\SeedGrant\Workflow::MIN_REVIEWERS && (! $asked || $mark !== null);

        return ['means' => $means, 'reviewers' => $means['total'] ?? null, 'count' => $count, 'development' => $mark,
            'total' => $done ? round($means['total'] + ($mark ?? 0), 1) : null];
    }

    /**
     * GMU can mark development and mentorship from screening on, whatever the reviewers are doing,
     * and change it until the note is decided. A mark still missing then can be added, once.
     */
    public function canMarkDevelopment(): bool
    {
        if ($this->call->form()->gmuCriterion() === null) {
            return false;
        }

        return in_array($this->status, [SeedGrant::SCREENED, SeedGrant::CONCEPT_REVIEW, SeedGrant::CONCEPT_REVISION], true)
            || ($this->development_mark === null && ! in_array($this->status, [SeedGrant::DRAFT, SeedGrant::SUBMITTED, SeedGrant::INELIGIBLE], true));
    }

    public function meetsThreshold(): bool
    {
        $m = $this->meanScores();

        return $this->call->form()->meetsThreshold($m);
    }

    public function approvalAt(string $level): ?SeedApproval
    {
        return $this->approvals->firstWhere('level', $level);
    }
}
